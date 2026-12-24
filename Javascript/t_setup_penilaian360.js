import { useRouter, useRoute, RouterLink } from 'vue-router'
import { ref, reactive, inject, onMounted, onBeforeMount, onBeforeUnmount, watchEffect, onActivated, computed, watch } from 'vue'

const router = useRouter()
const route = useRoute()
const store = inject('store') || {}
const swal = inject('swal') || { fire: (opts) => alert(opts.text || opts.title) }

const isRead = route.params?.id && route.params?.id !== 'create'
const actionText = ref(route.params?.id === 'create' ? 'Tambah' : route.query?.action || (isRead ? 'Read' : 'Tambah'))
const isRequesting = ref(false)
const modulPath = route.params?.modul
const apiTable = ref(null)
const formErrors = ref({})
const tsId = `ts=` + (Date.parse(new Date()))

const endpointApi = 't_assessment_period_setup'
const DEFAULT_MODUL = 't_setup_penilaian360'

onBeforeMount(() => {
  document.title = 'Setup Penilaian'
})

const authHeaders = () => ({
  'Content-Type': 'application/json',
  Authorization: store.user ? `${store.user.token_type} ${store.user.token}` : ''
})

const baseUrl = () => store.server?.url_backend || 'https://hrisstaging.temprina.com'

const getAllPages = async (url) => {
  let page = 1, all = []
  while (page <= 50) {
    const res = await fetch(`${url}${url.includes('?') ? '&' : '?'}page=${page}`, { headers: authHeaders() })
    if (!res.ok) break
    const json = await res.json()
    const rows = json.data || []
    all = all.concat(rows)
    if (!rows.length || !json.has_next) break
    page++
  }
  return all
}

const handleKeyDown = (event) => {
  if (event?.ctrlKey && event?.key === 's') {
    event.preventDefault()
    if (actionText.value !== 'Read') onSave(values.status || 'DRAFT')
  }
}

const values = reactive({
  name: '',
  start_date: '',
  end_date: '',
  status: 'DRAFT',
  is_active: true
})

const RULE_KEYS = ['SELF', 'PEER', 'MANAGER', 'SUBORDINATE', 'CROSS_DEPARTMENT']

const rules = reactive({
  SELF: true,
  PEER: true,
  MANAGER: true,
  SUBORDINATE: true,
  CROSS_DEPARTMENT: true
})

// Bobot (%) masing-masing jenis hubungan penilai (total wajib 100%)
const weights = reactive({
  SELF: 10,
  PEER: 20,
  MANAGER: 20,
  SUBORDINATE: 40,
  CROSS_DEPARTMENT: 10
})

watch(
  () => ({ ...rules }),
  (newRules) => {
    RULE_KEYS.forEach((k) => {
      if (!newRules[k]) {
        weights[k] = 0
      }
    })
  }
)

const totalWeight = computed(() => {
  return RULE_KEYS.reduce((sum, k) => {
    if (!rules[k]) return sum
    const val = Number(weights[k])
    return sum + (Number.isFinite(val) && val > 0 ? val : 0)
  }, 0)
})

const isWeightValid = computed(() => Math.abs(totalWeight.value - 100) < 0.01)

const distributeWeightsEvenly = () => {
  const activeKeys = RULE_KEYS.filter(k => rules[k])
  if (!activeKeys.length) {
    swal.fire({ icon: 'warning', text: 'Centang minimal 1 jenis hubungan penilai terlebih dahulu!' })
    return
  }
  const base = Math.floor(100 / activeKeys.length)
  let remainder = 100 - (base * activeKeys.length)
  RULE_KEYS.forEach((k) => {
    if (!rules[k]) {
      weights[k] = 0
    } else {
      weights[k] = base + (remainder > 0 ? 1 : 0)
      if (remainder > 0) remainder--
    }
  })
}

// Fokus Karyawan Yang Dinilai (Evaluatee)
const currentEvaluatee = reactive({
  id: null,
  nama: '',
  posisi: '',
  divisi: '',
  m_divisi_id: null,
  atasan_id: null
})

// Daftar Penilai (Evaluator) untuk currentEvaluatee
const currentEvaluators = ref([])
const assignmentList = ref([])

const sortedAssignmentList = computed(() => {
  return [...assignmentList.value].sort((a, b) => {
    const cmpName = String(a.evaluatee_nama || '').localeCompare(String(b.evaluatee_nama || ''))
    if (cmpName !== 0) return cmpName
    return String(a.relationship_type || '').localeCompare(String(b.relationship_type || ''))
  })
})

// ===== Tab Tampilan Section 3: 'SURVEY' (Per Pengisi Survey) vs 'FINAL' (Keseluruhan Siapa Dinilai Siapa) =====
const viewMode = ref('SURVEY')
const expandedGroups = ref({})
const surveySubmissions = ref([])
const searchRingkasan = ref('')
const selectedCabang = ref('')

const masterCabangMap = reactive({})
const masterCabangList = ref([])

const getKaryCabang = (id) => {
  const k = karyMap[String(id)]
  if (!k) return ''

  return (
    k['m_branch.name'] ||
    k.m_branch?.name ||
    (k.m_branch_id ? masterCabangMap[String(k.m_branch_id)] : '') ||
    ''
  )
}

const fetchMasterCabang = async () => {
  try {
    const res = await fetch(`${baseUrl()}/operation/m_branch?where=this.is_active=true&paginate=500&simplest=true`, {
      headers: authHeaders()
    })
    if (!res.ok) return
    const json = await res.json()
    const rows = json.data || json.rows || json || []
    if (Array.isArray(rows)) {
      const names = []
      for (const r of rows) {
        if (r.id && r.name) {
          masterCabangMap[String(r.id)] = r.name
          names.push(r.name)
        }
      }
      masterCabangList.value = [...new Set(names)].sort((a, b) => a.localeCompare(b))
    }
  } catch (e) {
    console.error('Gagal load m_branch:', e)
  }
}

const cabangOptions = computed(() => {
  const set = new Set(masterCabangList.value)
  for (const a of assignmentList.value) {
    const c1 = a.evaluatee_cabang || getKaryCabang(a.evaluatee_id)
    const c2 = a.evaluator_cabang || getKaryCabang(a.evaluator_id)
    if (c1 && c1 !== '-') set.add(c1)
    if (c2 && c2 !== '-') set.add(c2)
  }
  for (const s of surveySubmissions.value) {
    const c = s.kary_cabang || getKaryCabang(s.kary_id)
    if (c && c !== '-') set.add(c)
  }
  return [...set].sort((a, b) => String(a).localeCompare(String(b)))
})

const filteredSurveySubmissions = computed(() => {
  const q = String(searchRingkasan.value || '').trim().toLowerCase()
  const cab = String(selectedCabang.value || '').trim()

  return surveySubmissions.value.filter(srv => {
    const srvCab = srv.kary_cabang || getKaryCabang(srv.kary_id)
    if (cab && srvCab !== cab) return false
    if (!q) return true
    const matchPengisi =
      String(srv.kary_nama || '').toLowerCase().includes(q) ||
      String(srv.kary_divisi || '').toLowerCase().includes(q)
    const matchIncoming = srv.incomingList.some(inc =>
      String(inc.kary_nama || '').toLowerCase().includes(q) ||
      String(inc.kary_divisi || '').toLowerCase().includes(q)
    )
    const matchOutgoing = srv.outgoingList.some(out =>
      String(out.kary_nama || '').toLowerCase().includes(q) ||
      String(out.kary_divisi || '').toLowerCase().includes(q)
    )
    return matchPengisi || matchIncoming || matchOutgoing
  })
})

const switchViewMode = (mode) => {
  if (viewMode.value === mode) return
  viewMode.value = mode
  expandedGroups.value = {}
}

const toggleGroup = (prefix, id) => {
  const key = `${prefix}-${id}`
  expandedGroups.value[key] = !expandedGroups.value[key]
}

const groupedFinalEvaluatees = computed(() => {
  const cab = String(selectedCabang.value || '').trim()
  const map = new Map()

  for (const a of assignmentList.value) {
    const key = String(a.evaluatee_id)
    if (!map.has(key)) {
      map.set(key, {
        evaluatee_id: a.evaluatee_id,
        evaluatee_nama: a.evaluatee_nama,
        evaluatee_divisi: a.evaluatee_divisi,
        evaluatee_cabang: a.evaluatee_cabang || getKaryCabang(a.evaluatee_id),
        items: [],
        counts: {},
        approvedCount: 0,
        rejectedCount: 0,
        pendingCount: 0
      })
    }
    const g = map.get(key)
    g.items.push(a)
    g.counts[a.relationship_type] = (g.counts[a.relationship_type] || 0) + 1
    if (a.approval_status === 'APPROVED') g.approvedCount++
    else if (a.approval_status === 'REJECTED') g.rejectedCount++
    else g.pendingCount++
  }

  const q = String(searchRingkasan.value || '').trim().toLowerCase()
  return [...map.values()]
    .filter(g => {
      if (cab && g.evaluatee_cabang !== cab) return false

      if (!q) return true
      const matchEvaluatee =
        String(g.evaluatee_nama || '').toLowerCase().includes(q) ||
        String(g.evaluatee_divisi || '').toLowerCase().includes(q)
      const matchEvaluator = g.items.some(it =>
        String(it.evaluator_nama || '').toLowerCase().includes(q) ||
        String(it.evaluator_divisi || '').toLowerCase().includes(q)
      )
      return matchEvaluatee || matchEvaluator
    })
    .sort((a, b) => String(a.evaluatee_nama || '').localeCompare(String(b.evaluatee_nama || '')))
    .map(g => ({
      ...g,
      items: [...g.items].sort((x, y) =>
        String(x.relationship_type || '').localeCompare(String(y.relationship_type || ''))
      )
    }))
})

const expandAll = () => {
  const next = {}
  if (viewMode.value === 'SURVEY') {
    filteredSurveySubmissions.value.forEach(s => { next[`SURVEY-${s.survey_id}`] = true })
  } else {
    groupedFinalEvaluatees.value.forEach(g => { next[`FINAL-${g.evaluatee_id}`] = true })
  }
  expandedGroups.value = next
}
const collapseAll = () => { expandedGroups.value = {} }

// ===== AKSI APPROVAL (ACC / TOLAK) PENILAI (SINKRON SURVEY & MATRIKS FINAL) =====
const setRowApproval = (row, decision) => {
  row.approval_status = decision
  const isAcc = decision === 'APPROVED' ? true : (decision === 'REJECTED' ? false : null)

  for (const srv of surveySubmissions.value) {
    for (const inc of srv.incomingList) {
      if (
        (row.survey_detail_id && String(inc.detail_id) === String(row.survey_detail_id)) ||
        (String(srv.kary_id) === String(row.evaluatee_id) && String(inc.kary_id) === String(row.evaluator_id) && inc.relationship_type === row.relationship_type)
      ) {
        inc.is_approved = isAcc
      }
    }
    for (const out of srv.outgoingList) {
      if (
        (row.survey_detail_id && String(out.detail_id) === String(row.survey_detail_id)) ||
        (String(out.kary_id) === String(row.evaluatee_id) && String(srv.kary_id) === String(row.evaluator_id) && out.relationship_type === row.relationship_type)
      ) {
        out.is_approved = isAcc
      }
    }
  }
}

const setGroupApproval = (g, decision) => {
  assignmentList.value.forEach(a => {
    if (String(a.evaluatee_id) === String(g.evaluatee_id)) {
      setRowApproval(a, decision)
    }
  })
}

const approveAllAssignments = () => {
  assignmentList.value.forEach(a => {
    setRowApproval(a, 'APPROVED')
  })
}

// Ambil status approval saat ini untuk 1 item di tab Hasil Survey (sinkron dengan assignmentList)
const getSurveyItemStatus = (srv, item, direction) => {
  const evaluateeId = direction === 'INCOMING' ? srv.kary_id : item.kary_id
  const evaluatorId = direction === 'INCOMING' ? item.kary_id : srv.kary_id

  const matched = assignmentList.value.find(
    a =>
      (item.detail_id && String(a.survey_detail_id) === String(item.detail_id)) ||
      (String(a.evaluatee_id) === String(evaluateeId) &&
       String(a.evaluator_id) === String(evaluatorId) &&
       a.relationship_type === item.relationship_type)
  )

  if (matched) return matched.approval_status || 'PENDING'
  if (item.is_approved === false) return 'REJECTED'
  if (item.is_approved === true) return 'APPROVED'
  return 'PENDING'
}

// Ubah status 1 baris detail di tab Hasil Survey (A atau B)
const setSurveyDetailApproval = (srv, item, direction, decision) => {
  const isAcc = decision === 'APPROVED' ? true : (decision === 'REJECTED' ? false : null)
  item.is_approved = isAcc

  const evaluateeId = direction === 'INCOMING' ? srv.kary_id : item.kary_id
  const evaluatorId = direction === 'INCOMING' ? item.kary_id : srv.kary_id

  const matched = assignmentList.value.find(
    a =>
      (item.detail_id && String(a.survey_detail_id) === String(item.detail_id)) ||
      (String(a.evaluatee_id) === String(evaluateeId) &&
       String(a.evaluator_id) === String(evaluatorId) &&
       a.relationship_type === item.relationship_type)
  )

  if (matched) {
    matched.approval_status = decision
  } else {
    upsertAssignment({
      evaluatee_id: evaluateeId,
      evaluatee_nama: direction === 'INCOMING' ? srv.kary_nama : item.kary_nama,
      evaluatee_divisi: direction === 'INCOMING' ? srv.kary_divisi : item.kary_divisi,
      evaluatee_cabang: direction === 'INCOMING' ? srv.kary_cabang : item.kary_cabang,
      evaluator_id: evaluatorId,
      evaluator_nama: direction === 'INCOMING' ? item.kary_nama : srv.kary_nama,
      evaluator_divisi: direction === 'INCOMING' ? item.kary_divisi : srv.kary_divisi,
      evaluator_cabang: direction === 'INCOMING' ? item.kary_cabang : srv.kary_cabang,
      relationship_type: item.relationship_type,
      source: direction === 'INCOMING' ? 'Survey (Usulan Penilai)' : 'Survey (Pengajuan Menilai)',
      status: 'Pending',
      approval_status: decision,
      survey_detail_id: item.detail_id
    })
  }
}

// ACC / Tolak semua usulan (incoming & outgoing) dari 1 pengisi survey sekaligus
const setSurveyGroupApproval = (srv, decision) => {
  for (const inc of srv.incomingList) {
    if (inc.relationship_type === 'PEER' && !rules.PEER) continue
    if (inc.relationship_type === 'CROSS_DEPARTMENT' && !rules.CROSS_DEPARTMENT) continue
    setSurveyDetailApproval(srv, inc, 'INCOMING', decision)
  }
  for (const out of srv.outgoingList) {
    if (out.relationship_type === 'PEER' && !rules.PEER) continue
    if (out.relationship_type === 'CROSS_DEPARTMENT' && !rules.CROSS_DEPARTMENT) continue
    setSurveyDetailApproval(srv, out, 'OUTGOING', decision)
  }
}

const approvalSummary = computed(() => {
  let approved = 0, rejected = 0, pending = 0
  for (const a of assignmentList.value) {
    if (a.approval_status === 'APPROVED') approved++
    else if (a.approval_status === 'REJECTED') rejected++
    else pending++
  }
  return { approved, rejected, pending }
})

const fetchSurveySubmissionsForPeriod = async (periodId) => {
  if (!periodId || periodId === 'create') return []
  const surveys = await getAllPages(
    `${baseUrl()}/operation/t_survey_penilai_360?where=this.t_setup_360_id=${periodId} and this.status='SUBMITTED'&simplest=false&transform=false`
  )
  if (!surveys.length) return []

  const surveyIds = surveys.map(s => s.id).join(',')
  const details = await getAllPages(
    `${baseUrl()}/operation/t_survey_penilai_360_d?where=this.t_survey_penilai_360_id in (${surveyIds})&simplest=false&transform=false`
  )

  const allKaryIds = [
    ...surveys.map(s => s.m_kary_id),
    ...details.map(d => d.nominated_kary_id)
  ]
  await loadKaryByIds(allKaryIds)

  return surveys.map(srv => {
    const srvDetails = details.filter(d => String(d.t_survey_penilai_360_id) === String(srv.id))
    const incomingList = []
    const outgoingList = []

    for (const det of srvDetails) {
      const targetId = det.nominated_kary_id
      if (!targetId) continue
      const isCross = String(det.hubungan_usulan || '').toLowerCase().includes('lintas')
      const rowObj = {
        detail_id: det.id,
        kary_id: targetId,
        kary_nama: getKaryName(targetId),
        kary_divisi: getKaryDivisi(targetId),
        kary_cabang: getKaryCabang(targetId),
        hubungan_usulan: det.hubungan_usulan || 'Rekan Kerja',
        relationship_type: isCross ? 'CROSS_DEPARTMENT' : 'PEER',
        alasan: det.alasan || '-',
        is_approved: det.is_approved
      }
      if (det.tipe_nominasi === 'MENILAI') {
        outgoingList.push(rowObj)
      } else {
        incomingList.push(rowObj)
      }
    }

    return {
      survey_id: srv.id,
      kary_id: srv.m_kary_id,
      kary_nama: getKaryName(srv.m_kary_id),
      kary_divisi: getKaryDivisi(srv.m_kary_id),
      kary_cabang: getKaryCabang(srv.m_kary_id),
      tanggal: srv.tanggal ? String(srv.tanggal).slice(0, 10) : '-',
      catatan: srv.catatan || '',
      incomingList,
      outgoingList
    }
  }).sort((a, b) => String(a.kary_nama).localeCompare(String(b.kary_nama)))
}

const karyMap = {}

const loadKaryByIds = async (ids) => {
  const unique = [...new Set(ids.filter(Boolean).map(String))].filter(id => !karyMap[id])
  await Promise.all(unique.map(async (id) => {
    try {
      const r = await fetch(`${baseUrl()}/operation/m_kary/${id}?simplest=false&join=true&transform=false`, { headers: authHeaders() })
      if (!r.ok) return
      const j = await r.json()
      karyMap[id] = j.data ?? j
    } catch (e) {
      console.error('Gagal ambil karyawan', id, e)
    }
  }))
}

const getKaryName = (id) => karyMap[String(id)]?.nama_lengkap || `Karyawan ID: ${id}`
const getKaryDivisi = (id) => {
  const k = karyMap[String(id)]
  return k?.['m_divisi.name_old'] || k?.['m_divisi.name'] || k?.m_divisi?.name_old || k?.divisi || '-'
}

// Deteksi otomatis jenis hubungan berdasarkan data master karyawan (m_kary)
const detectRelationshipType = (evaluateeObj, evaluatorObj) => {
  if (!evaluateeObj || !evaluatorObj) return 'PEER'

  const evaleeId = String(evaluateeObj.id || '')
  const evalorId = String(evaluatorObj.id || '')
  if (evaleeId && evaleeId === evalorId) return 'SELF'

  const evaleeAtasan = String(evaluateeObj.atasan_id || '')
  const evalorAtasan = String(evaluatorObj.atasan_id || '')

  if (evaleeAtasan && evaleeAtasan === evalorId) return 'SUBORDINATE'
  if (evalorAtasan && evalorAtasan === evaleeId) return 'MANAGER'

  const evaleeDiv = evaluateeObj.m_divisi_id ?? evaluateeObj['m_divisi.id'] ?? evaluateeObj.m_divisi?.id
  const evalorDiv = evaluatorObj.m_divisi_id ?? evaluatorObj['m_divisi.id'] ?? evaluatorObj.m_divisi?.id

  if (evaleeDiv && evalorDiv && String(evaleeDiv) === String(evalorDiv)) {
    return 'PEER'
  }
  return 'CROSS_DEPARTMENT'
}

onMounted(async () => {
  window.addEventListener('keydown', handleKeyDown)
  await fetchMasterCabang()

  const recordId = route.params?.id
  const copyId = route.query?.copy_id
  const targetLoadId = (recordId && recordId !== 'create') ? recordId : copyId

  if (targetLoadId) {
    isRequesting.value = true
    try {
      const res = await fetch(`${baseUrl()}/operation/${endpointApi}/${targetLoadId}`, {
        headers: authHeaders()
      })
      const dataRes = await res.json()
      const record = dataRes.data || dataRes

      if (record) {
        values.name = copyId ? `${record.name || ''} (Copy)` : (record.name || '')
        values.start_date = record.start_date || ''
        values.end_date = record.end_date || ''
        values.status = copyId ? 'DRAFT' : (record.status || 'DRAFT')

        if (record.rules) {
          try {
            const parsedRules = typeof record.rules === 'string' ? JSON.parse(record.rules) : record.rules
            if (typeof parsedRules === 'object' && parsedRules !== null) {
              RULE_KEYS.forEach(key => {
                const entry = parsedRules[key]
                if (typeof entry === 'object' && entry !== null) {
                  rules[key] = Boolean(entry.enabled)
                  weights[key] = rules[key] ? Number(entry.weight ?? 0) : 0
                } else if (Object.prototype.hasOwnProperty.call(parsedRules, key)) {
                  rules[key] = Boolean(entry)
                  if (!rules[key]) weights[key] = 0
                }
              })
              if (parsedRules._weights && typeof parsedRules._weights === 'object') {
                RULE_KEYS.forEach(key => {
                  weights[key] = rules[key] ? Number(parsedRules._weights[key] ?? weights[key]) : 0
                })
              }
            }
          } catch (e) {
            console.error('Gagal parse rules:', e)
          }
        }
      }

      // 1. Muat data survey lebih dulu
      surveySubmissions.value = await fetchSurveySubmissionsForPeriod(targetLoadId)

      const surveySourceMap = new Map()
      for (const srv of surveySubmissions.value) {
        for (const inc of srv.incomingList) {
          const k = `${srv.kary_id}_${inc.kary_id}_${inc.relationship_type}`
          surveySourceMap.set(k, {
            source: 'Survey (Usulan Penilai)',
            detail_id: inc.detail_id,
            is_approved: inc.is_approved
          })
        }
        for (const out of srv.outgoingList) {
          const k = `${out.kary_id}_${srv.kary_id}_${out.relationship_type}`
          surveySourceMap.set(k, {
            source: 'Survey (Pengajuan Menilai)',
            detail_id: out.detail_id,
            is_approved: out.is_approved
          })
        }
      }

      // 2. Muat assignment yang sudah tersimpan
      const assignRes = await fetch(`${baseUrl()}/operation/t_assessment_assignment_360?where=this.t_assessment_period_setup_id=${targetLoadId}&simplest=false&transform=false`, {
        headers: authHeaders()
      })
      const assignData = await assignRes.json()
      const listRows = assignData.data || assignData.rows || assignData || []

      if (Array.isArray(listRows) && listRows.length > 0) {
        await loadKaryByIds(listRows.flatMap(r => [r.evaluator_id, r.evaluatee_id]))

        assignmentList.value = listRows.map(item => {
          const pairKey = `${item.evaluatee_id}_${item.evaluator_id}_${item.relationship_type}`
          const srvMeta = surveySourceMap.get(pairKey)
          const evaleeObj = karyMap[String(item.evaluatee_id)]
          const evalorObj = karyMap[String(item.evaluator_id)]

          let resolvedSource = item.source
          if (!resolvedSource) {
            if (srvMeta) {
              resolvedSource = srvMeta.source
            } else if (item.relationship_type === 'SELF') {
              resolvedSource = 'Otomatis Sistem'
            } else if (item.relationship_type === 'SUBORDINATE' && String(evaleeObj?.atasan_id) === String(item.evaluator_id)) {
              resolvedSource = 'Struktur Atasan'
            } else if (item.relationship_type === 'MANAGER' && String(evalorObj?.atasan_id) === String(item.evaluatee_id)) {
              resolvedSource = 'Struktur Bawahan'
            } else {
              resolvedSource = 'Manual HRD'
            }
          }

          // Default PENDING; hanya APPROVED jika memang sudah di-ACC sebelumnya (status === 'Approved' atau periode POSTED)
          let resolvedApproval = 'PENDING'
          if (!copyId) {
            if (item.status === 'Approved' || values.status === 'POSTED') {
              resolvedApproval = 'APPROVED'
            } else if (item.status === 'Rejected' || srvMeta?.is_approved === false) {
              resolvedApproval = 'REJECTED'
            }
          }

          return {
            evaluator_id: item.evaluator_id,
            evaluator_nama: getKaryName(item.evaluator_id),
            evaluator_divisi: getKaryDivisi(item.evaluator_id),
            evaluator_cabang: getKaryCabang(item.evaluator_id),
            evaluatee_id: item.evaluatee_id,
            evaluatee_nama: getKaryName(item.evaluatee_id),
            evaluatee_divisi: getKaryDivisi(item.evaluatee_id),
            evaluatee_cabang: getKaryCabang(item.evaluatee_id),
            relationship_type: item.relationship_type,
            source: resolvedSource,
            status: copyId ? 'Pending' : (item.status || 'Pending'),
            approval_status: resolvedApproval,
            survey_detail_id: srvMeta?.detail_id || null
          }
        })
      }

      // 3. Masukkan usulan survey yang belum ada di assignment sebagai PENDING (atau REJECTED jika sudah ditolak)
      if (!copyId) {
        for (const srv of surveySubmissions.value) {
          for (const inc of srv.incomingList) {
            if (inc.relationship_type === 'PEER' && !rules.PEER) continue
            if (inc.relationship_type === 'CROSS_DEPARTMENT' && !rules.CROSS_DEPARTMENT) continue
            upsertAssignment({
              evaluatee_id: srv.kary_id,
              evaluatee_nama: srv.kary_nama,
              evaluatee_divisi: srv.kary_divisi,
              evaluatee_cabang: srv.kary_cabang,
              evaluator_id: inc.kary_id,
              evaluator_nama: inc.kary_nama,
              evaluator_divisi: inc.kary_divisi,
              evaluator_cabang: inc.kary_cabang,
              relationship_type: inc.relationship_type,
              source: 'Survey (Usulan Penilai)',
              status: 'Pending',
              approval_status: inc.is_approved === false ? 'REJECTED' : 'PENDING',
              survey_detail_id: inc.detail_id
            })
          }
          for (const out of srv.outgoingList) {
            if (out.relationship_type === 'PEER' && !rules.PEER) continue
            if (out.relationship_type === 'CROSS_DEPARTMENT' && !rules.CROSS_DEPARTMENT) continue
            upsertAssignment({
              evaluatee_id: out.kary_id,
              evaluatee_nama: out.kary_nama,
              evaluatee_divisi: out.kary_divisi,
              evaluatee_cabang: out.kary_cabang,
              evaluator_id: srv.kary_id,
              evaluator_nama: srv.kary_nama,
              evaluator_divisi: srv.kary_divisi,
              evaluator_cabang: srv.kary_cabang,
              relationship_type: out.relationship_type,
              source: 'Survey (Pengajuan Menilai)',
              status: 'Pending',
              approval_status: out.is_approved === false ? 'REJECTED' : 'PENDING',
              survey_detail_id: out.detail_id
            })
          }
        }
      }

      currentEvaluatee.id = null
      currentEvaluatee.nama = ''
      currentEvaluatee.posisi = ''
      currentEvaluatee.divisi = ''
      currentEvaluatee.m_divisi_id = null
      currentEvaluatee.atasan_id = null
      currentEvaluators.value = []
    } catch (err) {
      console.error('Gagal mengambil data detail:', err)
    } finally {
      isRequesting.value = false
    }
  }
})

onBeforeUnmount(() => window.removeEventListener('keydown', handleKeyDown))

function onBack() {
  router.replace('/' + (modulPath || DEFAULT_MODUL))
}

const apiKaryAll = computed(() => ({
  url: `${baseUrl()}/operation/m_kary`,
  headers: authHeaders(),
  params: {
    simplest: false,
    transform: false,
    join: true,
    where: `this.is_active = true`,
    searchfield: 'this.kode,this.nama_lengkap,m_posisi.name,m_divisi.name_old'
  },
  onsuccess(response) {
    response.page = response.current_page
    response.hasNext = response.has_next
    return response
  }
}))

// Handler Saat 1 Karyawan Yang Dinilai (Evaluatee) Dipilih
const onEvaluateeSelectedMain = async (kary) => {
  if (!kary) {
    currentEvaluatee.id = null
    currentEvaluatee.nama = ''
    currentEvaluatee.posisi = ''
    currentEvaluatee.divisi = ''
    currentEvaluatee.m_divisi_id = null
    currentEvaluatee.atasan_id = null
    currentEvaluators.value = []
    return
  }

  karyMap[String(kary.id)] = kary
  currentEvaluatee.id = kary.id
  currentEvaluatee.nama = kary.nama_lengkap || ''
  currentEvaluatee.posisi = kary['m_posisi.name'] || kary.posisi || '-'
  currentEvaluatee.divisi = kary['m_divisi.name_old'] || kary.divisi || '-'
  currentEvaluatee.m_divisi_id = kary.m_divisi_id
  currentEvaluatee.atasan_id = kary.atasan_id

  const existing = assignmentList.value.filter(a => String(a.evaluatee_id) === String(kary.id))
  if (existing.length > 0) {
    currentEvaluators.value = existing.map(item => ({
      evaluator_id: item.evaluator_id,
      nama: item.evaluator_nama,
      divisi: item.evaluator_divisi,
      relationship_type: item.relationship_type,
      source: item.source || 'Tersimpan',
      approval_status: item.approval_status || 'PENDING'
    }))
    return
  }

  const defaults = []
  if (rules.SELF) {
    defaults.push({
      evaluator_id: kary.id,
      nama: kary.nama_lengkap,
      divisi: currentEvaluatee.divisi,
      relationship_type: 'SELF',
      source: 'Otomatis Sistem',
      approval_status: 'APPROVED'
    })
  }

  if (rules.SUBORDINATE && kary.atasan_id) {
    await loadKaryByIds([kary.atasan_id])
    if (karyMap[String(kary.atasan_id)]) {
      defaults.push({
        evaluator_id: kary.atasan_id,
        nama: getKaryName(kary.atasan_id),
        divisi: getKaryDivisi(kary.atasan_id),
        relationship_type: 'SUBORDINATE',
        source: 'Struktur Atasan',
        approval_status: 'APPROVED'
      })
    }
  }

  currentEvaluators.value = defaults
}

// Modal Tambah Penilai Manual untuk Karyawan Yang Dinilai
const showAddModal = ref(false)
const formEvaluator = reactive({
  evaluator_id: null,
  evaluator_nama: '',
  evaluator_divisi: '',
  relationship_type: ''
})

const onAddEvaluatorModal = () => {
  if (!currentEvaluatee.id) {
    swal.fire({ icon: 'warning', title: 'Perhatian', text: 'Pilih Karyawan Yang Dinilai terlebih dahulu!' })
    return
  }
  formEvaluator.evaluator_id = null
  formEvaluator.evaluator_nama = ''
  formEvaluator.evaluator_divisi = ''
  formEvaluator.relationship_type = ''
  showAddModal.value = true
}

const onModalEvaluatorSelected = async (row) => {
  if (!row) {
    formEvaluator.evaluator_id = null
    formEvaluator.evaluator_nama = ''
    formEvaluator.evaluator_divisi = ''
    formEvaluator.relationship_type = ''
    return
  }

  karyMap[String(row.id)] = row
  if (!karyMap[String(currentEvaluatee.id)] && currentEvaluatee.id) {
    await loadKaryByIds([currentEvaluatee.id])
  }

  const evaleeObj = karyMap[String(currentEvaluatee.id)] || currentEvaluatee
  formEvaluator.evaluator_id = row.id
  formEvaluator.evaluator_nama = row.nama_lengkap || ''
  formEvaluator.evaluator_divisi = row['m_divisi.name_old'] || row.m_divisi?.name_old || row.divisi || '-'
  formEvaluator.relationship_type = detectRelationshipType(evaleeObj, row)
}

const onSaveEvaluatorToTempList = () => {
  if (!formEvaluator.evaluator_id) {
    swal.fire({ icon: 'warning', title: 'Perhatian', text: 'Pilih Karyawan Penilai terlebih dahulu!' })
    return
  }

  const detectedType = formEvaluator.relationship_type || 'PEER'
  const isDuplicate = currentEvaluators.value.some(
    e => String(e.evaluator_id) === String(formEvaluator.evaluator_id) && e.relationship_type === detectedType
  )
  if (isDuplicate) {
    swal.fire({ icon: 'warning', text: 'Penilai tersebut sudah ada di daftar.' })
    return
  }

  currentEvaluators.value.push({
    evaluator_id: formEvaluator.evaluator_id,
    nama: formEvaluator.evaluator_nama,
    divisi: formEvaluator.evaluator_divisi,
    relationship_type: detectedType,
    source: 'Manual HRD',
    approval_status: 'APPROVED'
  })

  showAddModal.value = false
}

// Simpan Daftar Penilai milik currentEvaluatee ke Ringkasan Assignment Final
const onCommitEvaluateeSetup = () => {
  if (!currentEvaluatee.id || currentEvaluators.value.length === 0) {
    swal.fire({ icon: 'warning', text: 'Pilih karyawan yang dinilai dan minimal 1 penilai!' })
    return
  }

  assignmentList.value = assignmentList.value.filter(a => String(a.evaluatee_id) !== String(currentEvaluatee.id))

  currentEvaluators.value.forEach(ev => {
    assignmentList.value.push({
      evaluatee_id: currentEvaluatee.id,
      evaluatee_nama: currentEvaluatee.nama,
      evaluatee_divisi: currentEvaluatee.divisi,
      evaluatee_cabang: getKaryCabang(currentEvaluatee.id),
      evaluator_id: ev.evaluator_id,
      evaluator_nama: ev.nama,
      evaluator_divisi: ev.divisi,
      evaluator_cabang: getKaryCabang(ev.evaluator_id),
      relationship_type: ev.relationship_type,
      source: ev.source || 'Manual HRD',
      status: 'Pending',
      approval_status: ev.approval_status || 'APPROVED'
    })
  })

  swal.fire({
    icon: 'success',
    title: 'Tersimpan!',
    text: `Daftar penilai untuk ${currentEvaluatee.nama} berhasil dimasukkan ke ringkasan!`,
    timer: 1200,
    showConfirmButton: false
  })

  currentEvaluatee.id = null
  currentEvaluatee.nama = ''
  currentEvaluatee.posisi = ''
  currentEvaluatee.divisi = ''
  currentEvaluatee.m_divisi_id = null
  currentEvaluatee.atasan_id = null
  currentEvaluators.value = []
}

// Helper menambahkan pasangan unik tanpa duplikat
const upsertAssignment = (item) => {
  const exists = assignmentList.value.some(
    a => String(a.evaluatee_id) === String(item.evaluatee_id) &&
         String(a.evaluator_id) === String(item.evaluator_id) &&
         a.relationship_type === item.relationship_type
  )
  if (!exists) {
    assignmentList.value.push(item)
    return true
  }
  return false
}

// Helper Generate Otomatis Struktur Jabatan (SELF, Atasan Langsung, Bawahan Langsung)
const appendStrukturJabatan = async () => {
  const allKary = await getAllPages(`${baseUrl()}/operation/m_kary?where=this.is_active=true&simplest=false&join=true&transform=false`)
  allKary.forEach(k => { karyMap[String(k.id)] = k })

  let addedCount = 0
  for (const k of allKary) {
    const kDiv = getKaryDivisi(k.id)
    const kCab = getKaryCabang(k.id)
    if (rules.SELF) {
      if (upsertAssignment({
        evaluatee_id: k.id,
        evaluatee_nama: k.nama_lengkap,
        evaluatee_divisi: kDiv,
        evaluatee_cabang: kCab,
        evaluator_id: k.id,
        evaluator_nama: k.nama_lengkap,
        evaluator_divisi: kDiv,
        evaluator_cabang: kCab,
        relationship_type: 'SELF',
        source: 'Otomatis Sistem',
        status: 'Pending',
        approval_status: 'APPROVED'
      })) addedCount++
    }

    if (k.atasan_id && karyMap[String(k.atasan_id)]) {
      const atasanNama = getKaryName(k.atasan_id)
      const atasanDiv = getKaryDivisi(k.atasan_id)
      const atasanCab = getKaryCabang(k.atasan_id)

      if (rules.SUBORDINATE) {
        if (upsertAssignment({
          evaluatee_id: k.id,
          evaluatee_nama: k.nama_lengkap,
          evaluatee_divisi: kDiv,
          evaluatee_cabang: kCab,
          evaluator_id: k.atasan_id,
          evaluator_nama: atasanNama,
          evaluator_divisi: atasanDiv,
          evaluator_cabang: atasanCab,
          relationship_type: 'SUBORDINATE',
          source: 'Struktur Atasan',
          status: 'Pending',
          approval_status: 'APPROVED'
        })) addedCount++
      }

      if (rules.MANAGER) {
        if (upsertAssignment({
          evaluatee_id: k.atasan_id,
          evaluatee_nama: atasanNama,
          evaluatee_divisi: atasanDiv,
          evaluatee_cabang: atasanCab,
          evaluator_id: k.id,
          evaluator_nama: k.nama_lengkap,
          evaluator_divisi: kDiv,
          evaluator_cabang: kCab,
          relationship_type: 'MANAGER',
          source: 'Struktur Bawahan',
          status: 'Pending',
          approval_status: 'APPROVED'
        })) addedCount++
      }
    }
  }
  return addedCount
}

const onGenerateAllAuto = async () => {
  const confirm = await swal.fire({
    icon: 'question',
    title: 'Generate Struktur Jabatan (Opsional)?',
    text: 'Sistem akan menambahkan pasangan penilai otomatis (Self, Atasan Langsung, & Bawahan Langsung) sesuai aturan aktif pada Section 1 ke daftar ringkasan.',
    showCancelButton: true,
    confirmButtonText: 'Ya, Generate Sekarang',
    cancelButtonText: 'Batal'
  })
  if (!confirm.isConfirmed) return

  try {
    isRequesting.value = true
    const addedCount = await appendStrukturJabatan()
    swal.fire({
      icon: 'success',
      title: 'Generate Selesai',
      text: `${addedCount} pasangan penilai dari struktur jabatan berhasil ditambahkan.`
    })
  } catch (err) {
    swal.fire({ icon: 'error', title: 'Gagal', text: String(err) })
  } finally {
    isRequesting.value = false
  }
}

// TARIK HASIL SURVEY KARYAWAN (t_survey_penilai_360 -> Rekap Survey & Matriks Final)
const onPullSurveyResults = async () => {
  const recordId = route.params?.id
  if (!recordId || recordId === 'create') {
    swal.fire({
      icon: 'info',
      title: 'Periode Belum Tersimpan',
      text: 'Klik "Simpan & Buka Survey" terlebih dahulu agar periode ini muncul di form Survey Karyawan.'
    })
    return
  }

  try {
    isRequesting.value = true
    const fetched = await fetchSurveySubmissionsForPeriod(recordId)
    surveySubmissions.value = fetched

    if (!fetched.length) {
      swal.fire({
        icon: 'info',
        title: 'Belum Ada Survey Masuk',
        text: 'Belum ada karyawan yang men-submit Survey Penilai untuk periode ini.'
      })
      return
    }

    let addedCount = 0
    for (const srv of fetched) {
      if (rules.SELF) {
        if (upsertAssignment({
          evaluatee_id: srv.kary_id,
          evaluatee_nama: srv.kary_nama,
          evaluatee_divisi: srv.kary_divisi,
          evaluatee_cabang: srv.kary_cabang,
          evaluator_id: srv.kary_id,
          evaluator_nama: srv.kary_nama,
          evaluator_divisi: srv.kary_divisi,
          evaluator_cabang: srv.kary_cabang,
          relationship_type: 'SELF',
          source: 'Otomatis Sistem',
          status: 'Pending',
          approval_status: 'APPROVED'
        })) addedCount++
      }

      for (const inc of srv.incomingList) {
        if (inc.relationship_type === 'PEER' && !rules.PEER) continue
        if (inc.relationship_type === 'CROSS_DEPARTMENT' && !rules.CROSS_DEPARTMENT) continue
        if (upsertAssignment({
          evaluatee_id: srv.kary_id,
          evaluatee_nama: srv.kary_nama,
          evaluatee_divisi: srv.kary_divisi,
          evaluatee_cabang: srv.kary_cabang,
          evaluator_id: inc.kary_id,
          evaluator_nama: inc.kary_nama,
          evaluator_divisi: inc.kary_divisi,
          evaluator_cabang: inc.kary_cabang,
          relationship_type: inc.relationship_type,
          source: 'Survey (Usulan Penilai)',
          status: 'Pending',
          approval_status: 'PENDING',
          survey_detail_id: inc.detail_id
        })) addedCount++
      }

      for (const out of srv.outgoingList) {
        if (out.relationship_type === 'PEER' && !rules.PEER) continue
        if (out.relationship_type === 'CROSS_DEPARTMENT' && !rules.CROSS_DEPARTMENT) continue
        if (upsertAssignment({
          evaluatee_id: out.kary_id,
          evaluatee_nama: out.kary_nama,
          evaluatee_divisi: out.kary_divisi,
          evaluatee_cabang: out.kary_cabang,
          evaluator_id: srv.kary_id,
          evaluator_nama: srv.kary_nama,
          evaluator_divisi: srv.kary_divisi,
          evaluator_cabang: srv.kary_cabang,
          relationship_type: out.relationship_type,
          source: 'Survey (Pengajuan Menilai)',
          status: 'Pending',
          approval_status: 'PENDING',
          survey_detail_id: out.detail_id
        })) addedCount++
      }
    }

    viewMode.value = 'FINAL'
    expandAll()

    swal.fire({
      icon: 'success',
      title: 'Hasil Survey Ditarik!',
      text: `Ditemukan ${fetched.length} survey karyawan dan ${addedCount} usulan baru ditambahkan ke Matriks Final untuk di-ACC / Tolak.`
    })
  } catch (err) {
    swal.fire({ icon: 'error', title: 'Gagal Menarik Survey', text: String(err) })
  } finally {
    isRequesting.value = false
  }
}

// Simpan Setup (DRAFT / SURVEY / POSTED)
const onSave = async (targetStatus) => {
  const finalStatus = typeof targetStatus === 'string' ? targetStatus : (values.status || 'DRAFT')

  if (!values.name) {
    swal.fire({ icon: 'warning', text: 'Nama Periode Penilaian wajib diisi!' })
    return
  }

  const activeRuleCount = RULE_KEYS.filter(k => rules[k]).length
  if (activeRuleCount === 0) {
    swal.fire({ icon: 'warning', text: 'Centang minimal 1 jenis hubungan penilai pada Section 1!' })
    return
  }

  if (!isWeightValid.value) {
    swal.fire({
      icon: 'warning',
      title: 'Total Bobot Belum 100%',
      text: `Total bobot kategori yang aktif saat ini ${totalWeight.value}%. Sesuaikan hingga tepat 100% sebelum menyimpan.`
    })
    return
  }

  isRequesting.value = true

  try {

    // Jika POSTED, pastikan tidak ada usulan survey yang masih menggantung (PENDING) tanpa keputusan ACC/Tolak
    if (finalStatus === 'POSTED' && approvalSummary.value.pending > 0) {
      isRequesting.value = false
      swal.fire({
        icon: 'warning',
        title: 'Masih Ada Penilai Menunggu ACC',
        text: `Terdapat ${approvalSummary.value.pending} usulan penilai yang belum di-ACC atau Ditolak. Silakan tentukan ACC / Tolak terlebih dahulu pada Section 3.`
      })
      return
    }

    // Hanya penilai yang tidak ditolak (APPROVED) yang masuk ke assignment penilaian aktif
    const approvedAssignments = assignmentList.value.filter(a => a.approval_status !== 'REJECTED')

    if (finalStatus === 'POSTED' && approvedAssignments.length === 0) {
      isRequesting.value = false
      swal.fire({ icon: 'warning', text: 'Untuk mem-POSTED periode, minimal harus ada 1 penilai yang di-ACC!' })
      return
    }

    const recordId = route.params?.id
    const isEdit = recordId && recordId !== 'create'

    const headerUrl = isEdit
      ? `${baseUrl()}/operation/${endpointApi}/${recordId}`
      : `${baseUrl()}/operation/${endpointApi}`

    const headerMethod = isEdit ? 'PUT' : 'POST'

    const serializedRules = {
      ...rules,
      _weights: {
        SELF: rules.SELF ? Number(weights.SELF || 0) : 0,
        PEER: rules.PEER ? Number(weights.PEER || 0) : 0,
        MANAGER: rules.MANAGER ? Number(weights.MANAGER || 0) : 0,
        SUBORDINATE: rules.SUBORDINATE ? Number(weights.SUBORDINATE || 0) : 0,
        CROSS_DEPARTMENT: rules.CROSS_DEPARTMENT ? Number(weights.CROSS_DEPARTMENT || 0) : 0
      }
    }

    const headerPayload = {
      name: values.name,
      start_date: values.start_date,
      end_date: values.end_date,
      status: finalStatus,
      is_active: values.is_active ?? true,
      rules: JSON.stringify(serializedRules)
    }

    const resHeader = await fetch(headerUrl, {
      method: headerMethod,
      headers: authHeaders(),
      body: JSON.stringify(headerPayload)
    })

    const headerResult = await resHeader.json()
    if (!resHeader.ok) throw new Error(headerResult.message || 'Gagal menyimpan header periode.')

    const savedPeriodId = isEdit ? recordId : (headerResult.data?.id || headerResult.id)
    if (!savedPeriodId) throw new Error('ID Periode gagal didapatkan dari server.')

    // Sinkronkan status ACC / Tolak ke detail survey (t_survey_penilai_360_d.is_approved)
    for (const item of assignmentList.value) {
      if (item.survey_detail_id) {
        const isAcc = item.approval_status === 'APPROVED'
          ? true
          : (item.approval_status === 'REJECTED' ? false : null)
        await fetch(`${baseUrl()}/operation/t_survey_penilai_360_d/${item.survey_detail_id}`, {
          method: 'PUT',
          headers: authHeaders(),
          body: JSON.stringify({ is_approved: isAcc })
        }).catch(() => {})
      }
    }

    if (isEdit) {
      const old = await fetch(`${baseUrl()}/operation/t_assessment_assignment_360?where=this.t_assessment_period_setup_id=${savedPeriodId}&simplest=true&transform=false`, { headers: authHeaders() })
      const oldJson = await old.json()
      for (const a of (oldJson.data || [])) {
        await fetch(`${baseUrl()}/operation/t_assessment_assignment_360/${a.id}`, { method: 'DELETE', headers: authHeaders() })
      }
    }

    for (const item of approvedAssignments) {
      const detailPayload = {
        t_assessment_period_setup_id: savedPeriodId,
        evaluator_id: item.evaluator_id,
        evaluatee_id: item.evaluatee_id,
        relationship_type: item.relationship_type,
        status: item.approval_status === 'APPROVED' ? 'Approved' : 'Pending',
        is_active: 1
      }

      const resDetail = await fetch(`${baseUrl()}/operation/t_assessment_assignment_360`, {
        method: 'POST',
        headers: authHeaders(),
        body: JSON.stringify(detailPayload)
      })

      if (!resDetail.ok) {
        console.error('Gagal menyimpan detail assignment untuk:', item)
      }
    }

    values.status = finalStatus

    const msgMap = {
      DRAFT: 'Draft Setup Penilaian berhasil disimpan.',
      SURVEY: 'Periode disimpan & dibuka untuk Survey Penentuan Penilai oleh karyawan!',
      POSTED: 'Periode resmi di-POSTED dan siap digunakan untuk penilaian!'
    }

    await swal.fire({
      icon: 'success',
      title: 'Berhasil!',
      text: msgMap[finalStatus] || 'Data berhasil disimpan',
      timer: 1500,
      showConfirmButton: false
    })

    onBack()
  } catch (err) {
    swal.fire({ icon: 'error', title: 'Kesalahan', text: err.message })
  } finally {
    isRequesting.value = false
  }
}

// ===================== LANDING TABLE (TableApi) =====================
const activeBtn = ref(null)
const STATUS_BY_BTN = { 1: 'DRAFT', 2: 'SURVEY', 3: 'POSTED' }

function filterShowData(status, noBtn) {
  activeBtn.value = activeBtn.value === noBtn ? null : noBtn
  const st = activeBtn.value ? STATUS_BY_BTN[activeBtn.value] : null
  landing.api.params.where = st ? `this.status = '${st}'` : undefined
  apiTable.value?.reload()
}

const formatTanggal = ({ value }) => {
  if (!value) return '-'
  const d = new Date(value)
  if (isNaN(d)) return value
  return d.toLocaleDateString('id-ID', { day: '2-digit', month: '2-digit', year: 'numeric' })
}

const landing = reactive({
  actions: [
    {
      icon: 'eye',
      title: 'Read',
      class: 'bg-green-600 text-light-100',
      show: () => true,
      click(row) {
        router.push(`${route.path}/${row.id}?action=Read&` + tsId)
      }
    },
    {
      icon: 'edit',
      title: 'Edit / Tarik Hasil Survey',
      class: 'bg-blue-600 text-light-100',
      show: (row) => ['DRAFT', 'SURVEY'].includes(row['status']),
      click(row) {
        router.push(`${route.path}/${row.id}?action=Edit&` + tsId)
      }
    },
    {
      icon: 'poll',
      title: 'Buka Survey Penilai',
      class: 'bg-sky-600 text-light-100',
      show: (row) => row['status'] === 'DRAFT',
      async click(row) {
        const confirm = await swal.fire({
          icon: 'question',
          title: 'Buka Survey Penilai?',
          text: 'Karyawan akan dapat mengisi form Survey Penilai untuk periode ini.',
          showCancelButton: true,
          confirmButtonText: 'Ya, Buka Survey!'
        })
        if (confirm.isConfirmed) {
          try {
            const res = await fetch(`${baseUrl()}/operation/${endpointApi}/${row.id}`, {
              method: 'PUT',
              headers: authHeaders(),
              body: JSON.stringify({ status: 'SURVEY' })
            })
            if (!res.ok) throw new Error('Gagal membuka fase survey.')
            swal.fire({ icon: 'success', title: 'Survey Dibuka!', text: 'Status diubah menjadi SURVEY', timer: 1200, showConfirmButton: false })
            apiTable.value?.reload()
          } catch (err) {
            swal.fire({ icon: 'error', title: 'Kesalahan', text: err.message })
          }
        }
      }
    },
    {
      icon: 'copy',
      title: 'Copy / Duplikat',
      class: 'bg-yellow-500 text-light-100',
      show: () => true,
      click(row) {
        router.push(`${route.path}/create?copy_id=${row.id}&` + tsId)
      }
    },
    {
      icon: 'paper-plane',
      title: 'Post Periode',
      class: 'bg-purple-600 text-light-100',
      show: (row) => ['DRAFT', 'SURVEY'].includes(row['status']),
      async click(row) {
        const confirm = await swal.fire({
          icon: 'question',
          title: 'Post Periode Ini?',
          text: 'Status akan diubah menjadi POSTED dan periode siap digunakan untuk penilaian.',
          showCancelButton: true,
          confirmButtonText: 'Ya, Post!'
        })
        if (confirm.isConfirmed) {
          try {
            const res = await fetch(`${baseUrl()}/operation/${endpointApi}/${row.id}`, {
              method: 'PUT',
              headers: authHeaders(),
              body: JSON.stringify({ status: 'POSTED' })
            })
            if (!res.ok) throw new Error('Gagal mem-posting periode.')
            swal.fire({ icon: 'success', title: 'Berhasil!', text: 'Status berhasil diubah ke POSTED', timer: 1200, showConfirmButton: false })
            apiTable.value?.reload()
          } catch (err) {
            swal.fire({ icon: 'error', title: 'Kesalahan', text: err.message })
          }
        }
      }
    },
    {
      icon: 'trash',
      title: 'Hapus',
      class: 'bg-red-600 text-light-100',
      show: (row) => ['DRAFT', 'SURVEY'].includes(row['status']),
      async click(row) {
        const confirm = await swal.fire({
          icon: 'warning',
          title: 'Hapus Periode?',
          text: 'Data yang dihapus tidak dapat dikembalikan!',
          showCancelButton: true,
          confirmButtonText: 'Ya, Hapus!'
        })
        if (confirm.isConfirmed) {
          try {
            const asg = await fetch(`${baseUrl()}/operation/t_assessment_assignment_360?where=this.t_assessment_period_setup_id=${row.id}&simplest=true&transform=false`, { headers: authHeaders() })
            const asgJson = await asg.json()
            for (const a of (asgJson.data || [])) {
              await fetch(`${baseUrl()}/operation/t_assessment_assignment_360/${a.id}`, { method: 'DELETE', headers: authHeaders() })
            }

            const res = await fetch(`${baseUrl()}/operation/${endpointApi}/${row.id}`, {
              method: 'DELETE',
              headers: authHeaders()
            })

            if (!res.ok) {
              const j = await res.json().catch(() => ({}))
              throw new Error(j.message || 'Gagal menghapus data.')
            }

            swal.fire({ icon: 'success', title: 'Terhapus!', text: 'Data berhasil dihapus', timer: 1200, showConfirmButton: false })
            apiTable.value?.reload()
          } catch (err) {
            swal.fire({ icon: 'error', title: 'Kesalahan', text: err.message })
          }
        }
      }
    }
  ],
  api: {
    url: `${baseUrl()}/operation/${endpointApi}`,
    headers: authHeaders(),
    params: {
      simplest: true
    },
    onsuccess(response) {
      response.page = response.current_page
      response.hasNext = response.has_next
      return response
    }
  },
  columns: [
    {
      headerName: 'No',
      valueGetter: (p) => p.node.rowIndex + 1,
      width: 60,
      sortable: false, resizable: false, filter: false,
      cellClass: ['justify-center', 'bg-gray-50']
    },
    {
      flex: 1,
      field: 'name',
      headerName: 'Nama Periode',
      sortable: false, resizable: true, filter: 'ColFilter',
      cellClass: ['border-r', '!border-gray-200', 'justify-start']
    },
    {
      flex: 1,
      field: 'start_date',
      headerName: 'Tanggal Mulai',
      valueFormatter: formatTanggal,
      sortable: false, resizable: true, filter: 'ColFilter',
      cellClass: ['border-r', '!border-gray-200', 'justify-center']
    },
    {
      flex: 1,
      field: 'end_date',
      headerName: 'Tanggal Selesai',
      valueFormatter: formatTanggal,
      sortable: false, resizable: true, filter: 'ColFilter',
      cellClass: ['border-r', '!border-gray-200', 'justify-center']
    },
    {
      flex: 1,
      field: 'status',
      headerName: 'Status',
      sortable: false, resizable: true, filter: 'ColFilter',
      cellClass: ['border-r', '!border-gray-200', 'justify-center'],
      cellRenderer: ({ value }) => {
        const color = value === 'POSTED' ? '#10b981' : (value === 'SURVEY' ? '#2563eb' : '#6b7280')
        return `<span style="color: ${color}; font-weight: bold;">${value || 'DRAFT'}</span>`
      }
    }
  ]
})

onActivated(() => {
  if (apiTable.value && route.query.reload) apiTable.value.reload()
})

watchEffect(() => store.commit?.('set', ['isRequesting', isRequesting.value]))