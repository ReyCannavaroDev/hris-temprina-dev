import { useRouter, useRoute, RouterLink } from 'vue-router'
import { ref, readonly, reactive, inject, onMounted, onBeforeMount, onBeforeUnmount, computed, watchEffect, watch, onActivated } from 'vue'

const router = useRouter()
const route = useRoute()
const store = inject('store')
// console.log('test',store.user.data.id)
const swal = inject('swal')


const isRead = route.params.id && route.params.id !== 'create'
const actionText = ref(route.params.id === 'create' ? 'Tambah' : route.query.action)
const isBadForm = ref(false)
const isRequesting = ref(false)
const modulPath = route.params.modul
const currentMenu = store.currentMenu
const apiTable = ref(null)
const formErrors = ref({})
const tsId = `ts=` + (Date.parse(new Date()))
const isModalOpen = ref(false);
const kary = route.query.isKaryId
// console.log('kary', route.query.isKaryId)
const kary_id = ref(route.query.isKaryId)
const karyId = ref(null)

// ------------------------------ PERSIAPAN
const endpointApi = 't_jadwal_kerja_d_n'
onBeforeMount(() => {
  document.title = 'Transaksi Jadwal Kerja Karyawan'
})

let data = reactive({})
const user = JSON.parse(localStorage.getItem('user'))
const userLocal = JSON.parse(localStorage.getItem('user') || '{}')
const loggedInKaryData = ref(null)

const isUserHC = computed(() => {
  const u = store.user?.data || userLocal?.data || userLocal || user || {}
  const respoStored = JSON.parse(localStorage.getItem('respo') || '{}')
  const respoName = (respoStored?.name || '').toLowerCase()
  const isHcRole = respoName.includes('hc') || respoName.includes('hrd') || respoName.includes('admin') || respoName.includes('super') || respoName.includes('personalia')
  return u?.is_hc === true || u?.is_hc === 1 || u?.is_hc === '1' || (u?.user_type || '').toLowerCase() === 'admin' || (u?.user_type || '').toLowerCase() === 'superadmin' || isHcRole
})

const reloadRespo = () => {
  try {
    const stored = localStorage.getItem('respo')
    if (stored) {
      const respoValues = JSON.parse(stored)
      let sub = respoValues.m_subcomp_id ?? respoValues.subcomp_id ?? null
      let branch = respoValues.m_branch_id ?? respoValues.branch_id ?? null
      const respoSub = Array.isArray(sub) ? sub[0] : (typeof sub === 'string' && sub.startsWith('[') ? JSON.parse(sub)[0] : sub)
      const respoBranch = Array.isArray(branch) ? branch[0] : (typeof branch === 'string' && branch.startsWith('[') ? JSON.parse(branch)[0] : branch)

      data.subcomp_id = respoSub
      data.branch_id = respoBranch
      data.respo_id = respoValues.id ?? respoValues.m_respo_id ?? null

      if (typeof values !== 'undefined') {
        if (isUserHC.value || !values.m_branch_id) {
          values.m_subcomp_id = respoSub
          values.m_branch_id = respoBranch
          values.comp_id = respoValues.m_comp_id
        }
      }
    }
  } catch (e) {
    console.error('Error reloading respo:', e)
  }
}

const loadLoggedInKaryawan = async () => {
  const karyId = store.user?.data?.m_kary_id || userLocal?.data?.m_kary_id || userLocal?.m_kary_id || user?.m_kary_id
  if (!karyId) return
  try {
    const res = await fetch(`${store.server.url_backend}/operation/m_kary/${karyId}?join=true&transform=false`, {
      headers: {
        'Content-Type': 'application/json',
        Authorization: `${store.user.token_type} ${store.user.token}`
      }
    })
    if (res.ok) {
      const json = await res.json()
      loggedInKaryData.value = json.data ?? json
      if (!isUserHC.value && loggedInKaryData.value) {
        data.divisi_id = loggedInKaryData.value.m_divisi_id
        if (loggedInKaryData.value.m_branch_id) {
          data.branch_id = loggedInKaryData.value.m_branch_id
        }
        if (loggedInKaryData.value.m_subcomp_id) {
          data.subcomp_id = loggedInKaryData.value.m_subcomp_id
        }
        if (typeof values !== 'undefined' && !isRead) {
          values.m_branch_id = loggedInKaryData.value.m_branch_id
          values.m_subcomp_id = loggedInKaryData.value.m_subcomp_id
          values.m_divisi_id = loggedInKaryData.value.m_divisi_id
        }
      }
    }
  } catch (e) {
    console.error('Error fetching logged in kary data:', e)
  }
}

//  @if( $id )------------------- JS CONTENT ! PENTING JANGAN DIHAPUS

// HOT KEY
onMounted(() => {
  window.addEventListener('keydown', handleKeyDown);
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleKeyDown);

})

const handleKeyDown = (event) => {
  console.log(event)
  if (event?.ctrlKey && event?.key === 's') {
    event.preventDefault();
    onSave();
  }
}

let initialValues = {}
const changedValues = []

const values = reactive({
  status: 'AKTIF',
  m_kary_id: route.query.isKaryId
    ? (Array.isArray(route.query.isKaryId) ? route.query.isKaryId : String(route.query.isKaryId).split(',')).map(Number).filter(n => !isNaN(n) && n > 0)
    : [],
  atasan_id: store.user.data?.m_kary_id
})

const defaultValues = () => {
  values.status = 'AKTIF'
  if (!Array.isArray(values.m_kary_id)) {
    values.m_kary_id = []
  }
}

// Inisialisasi respo secara sinkron agar filter langsung aktif sebelum TableApi mount
reloadRespo()

const onReset = async (alert = false) => {
  let next = false
  if (alert) {
    swal.fire({
      icon: 'warning',
      text: 'Anda yakin akan mereset data ini?',
      showDenyButton: true
    }).then((res) => {
      if (res.isConfirmed) {
        if (isRead) {
          for (const key in initialValues) {
            values[key] = initialValues[key]
          }
        } else {
          for (const key in values) {
            delete values[key]
          }
          defaultValues()
        }
      }
    })
  }

  setTimeout(() => {
    defaultValues()
  }, 100)
}

const karyOptions = ref([])

onBeforeMount(async () => {
  await loadLoggedInKaryawan()
  reloadRespo()

  if (values.m_kary_id.length) {
    const res = await fetch(`${store.server.url_backend}/operation/m_kary?where=this.id IN (${values.m_kary_id.join(',')})&transform=true&join=true`, {
      headers: { 'Content-Type': 'application/json', Authorization: `${store.user.token_type} ${store.user.token}` }
    })
    const data = await res.json()
          karyOptions.value = Array.isArray(data.data) ? data.data : [];
  }

  if (isRead) {
    try {
      const editedId = route.params.id;
      const dataURL = `${store.server.url_backend}/operation/${endpointApi}/${route.params.id}`;
      isRequesting.value = true;

      const params = {
        transform: false,
        join: false,
        simplest: true,

      };
      const fixedParams = new URLSearchParams(params);

      const res = await fetch(dataURL + '?' + fixedParams, {
        headers: {
          'Content-Type': 'Application/json',
          Authorization: `${store.user.token_type} ${store.user.token}`
        },
      });

      if (!res.ok) throw new Error("Failed when trying to read data");

      const resultJson = await res.json();
      initialValues = resultJson.data;
    } catch (err) {
      console.log('TRACE ERROR MAP:', err.stack || err);
      isBadForm.value = true;
      swal.fire({
        icon: 'error',
        text: err,
        allowOutsideClick: false,
        confirmButtonText: 'Kembali',
      }).then(() => {
        router.back();
      });
    } finally {
      isRequesting.value = false;
    }
    // Assign ke values semua properti initialValues
    for (const key in initialValues) {
      if (key === 'm_kary_id') {
        let karyVal = initialValues[key];
        if (typeof karyVal === 'string' && karyVal.startsWith('[')) {
          try {
            karyVal = JSON.parse(karyVal);
          } catch (e) {}
        }
        let parsedKary = karyVal != null 
          ? (Array.isArray(karyVal) ? karyVal : [karyVal])
          : [];
        values[key] = parsedKary.map(k => typeof k === 'object' && k !== null ? (k.id || k.m_kary_id || k) : k);
      } else {
        values[key] = initialValues[key];
      }
    }

    if (initialValues && initialValues.t_jadwal_kerja_n_id) {
      const jadwalUrl = `${store.server.url_backend}/operation/t_jadwal_kerja_n/${initialValues.t_jadwal_kerja_n_id}`;
      const jadwalRes = await fetch(`${jadwalUrl}`, {
        headers: {
          'Content-Type': 'application/json',
          Authorization: `${store.user.token_type} ${store.user.token}`
        }
      });

      if (!jadwalRes.ok) throw new Error("Failed when trying to read jadwal kerja detail");

      const jadwalJson = await jadwalRes.json();
      console.log('jadwal kerja detail', jadwalJson.data?.t_jadwal_kerja_det_hari);
      if (Array.isArray(jadwalJson.data?.t_jadwal_kerja_det_hari)) {
        jadwalJson.data.t_jadwal_kerja_det_hari.forEach(item => {
          console.log('test isi jadwal kerja n', item);
        });
      }

      const rawList = jadwalJson.data?.t_jadwal_kerja_det_hari || jadwalJson.data?.t_jadwal_kerja_d_hari_n || [];
      detailArr.value = rawList.slice().sort((a, b) => getDayNum(a) - getDayNum(b)).map(item => ({
        ...item,
        day_num: getDayNum(item)
      }));
    }
  }
});

// Table Detail
const detailArr = ref([])

const dayMap = {
  'senin': 1, 'selasa': 2, 'rabu': 3, 'kamis': 4, 'jumat': 5, 'sabtu': 6, 'minggu': 7,
  'monday': 1, 'tuesday': 2, 'wednesday': 3, 'thursday': 4, 'friday': 5, 'saturday': 6, 'sunday': 7
};

function getDayNum(item) {
  if (item && item.day_num && Number(item.day_num) > 0) return Number(item.day_num);
  const name = String(item?.day || item?.hari || '').trim().toLowerCase();
  return dayMap[name] || 99;
}

function onJadwalSelected(response) {
  if (!response) return;
  values.m_group_barang = response?.tipe;
  const rawDetails = response?.t_jadwal_kerja_det_hari || response?.t_jadwal_kerja_d_hari_n || [];
  detailArr.value = rawDetails.slice().sort((a, b) => getDayNum(a) - getDayNum(b)).map(dt => ({
    ...dt,
    day_num: getDayNum(dt)
  }));
}

function onBack() {
  if (route.query.view_gaji) {
    router.replace('/t_info_gaji')
  } else if (route.query.view_gaji_final) {
    router.replace('/t_info_gaji')
  } else {
    router.replace('/' + modulPath)
  }
  return
}


async function onSave() {
  try {
    isRequesting.value = true

    const isCreating = ['Create', 'Copy', 'Tambah'].includes(actionText.value)
    const dataURL = `${store.server.url_backend}/operation/${endpointApi}${isCreating ? '' : '/' + route.params.id}`

    const basePayload = { ...values }
    delete basePayload.t_jadwal_kerja_d_hari_n
    delete basePayload.t_jadwal_kerja_det_hari

    let payloads = []
    if (isCreating) {
      const karyIds = Array.isArray(values.m_kary_id)
        ? values.m_kary_id.filter(Boolean)
        : (values.m_kary_id ? [values.m_kary_id] : [])
      if (karyIds.length === 0) {
        throw 'Karyawan wajib dipilih terlebih dahulu.'
      }
      payloads = karyIds.map(id => ({
        ...basePayload,
        m_kary_id: id
      }))
    } else {
      const scalarKaryId = Array.isArray(values.m_kary_id)
        ? (values.m_kary_id[0] ?? null)
        : values.m_kary_id
      if (!scalarKaryId) {
        throw 'Karyawan wajib dipilih terlebih dahulu.'
      }
      payloads = [{
        ...basePayload,
        m_kary_id: scalarKaryId
      }]
    }

    for (const payload of payloads) {
      const res = await fetch(dataURL, {
        method: isCreating ? 'POST' : 'PUT',
        headers: {
          'Content-Type': 'application/json',
          Authorization: `${store.user.token_type} ${store.user.token}`
        },
        body: JSON.stringify(payload)
      })

      const responseJson = await res.json()

      if (!res.ok) {
        formErrors.value = responseJson.errors || {}
        const errList = Array.isArray(formErrors.value)
          ? formErrors.value
          : Object.values(formErrors.value || {}).flat()
        const errorMessage = errList[0] || responseJson.message || 'Oops, terjadi kesalahan.'
        throw errorMessage
      }
    }

    router.replace(`/${modulPath}?reload=${Date.now()}`)
  } catch (err) {
    isBadForm.value = true
    swal.fire({
      icon: 'warning',
      text: err?.message || err
    })
  } finally {
    isRequesting.value = false
  }
}


//  @else----------------------- LANDING
const activeBtn = ref()
const infoOutstanding = ref(null)
const tanpaJadwalCount = ref(null)

async function loadSummaryTanpaJadwal() {
  try {
    const q = new URLSearchParams()
    if (data.subcomp_id) q.set('m_subcomp_id', data.subcomp_id)
    if (data.branch_id) q.set('m_branch_id', data.branch_id)
    if (!isUserHC.value && data.divisi_id) q.set('m_divisi_id', data.divisi_id)
    const res = await fetch(`${store.server.url_backend}/operation/m_kary/summary_tanpa_jadwal?${q.toString()}`, {
      headers: {
        'Content-Type': 'Application/json',
        Authorization: `${store.user.token_type} ${store.user.token}`
      }
    })
    if (!res.ok) throw new Error('HTTP ' + res.status)
    const json = await res.json()
    tanpaJadwalCount.value = Number(json?.data?.count ?? json?.count ?? 0)
  } catch (err) {
    tanpaJadwalCount.value = null
  }
}

onBeforeMount(async () => {
  reloadRespo()
  await loadLoggedInKaryawan()
  loadSummaryTanpaJadwal()
  if (apiTable.value) {
    apiTable.value.reload()
  }
})

function multiCreate(items) {
  if (!items || !Array.isArray(items)) return;
  const ids = (items || [])
    .map(i => (typeof i === 'object' && i !== null ? (i.id ?? i.m_kary_id ?? i['m_kary.id']) : i))
    .map(Number)
    .filter(n => !isNaN(n) && n > 0)
  if (ids.length === 0) return;
  router.push(`${route.path}/create?isKaryId=${ids.join(',')}&ts=${Date.now()}`)
}


function openOutstanding() {
  infoOutstanding.value?.onEnter()
}

function filterShowData(params, noBtn) {
  if (activeBtn.value === noBtn) {
    activeBtn.value = null
  } else {
    activeBtn.value = noBtn
  }
  
  if (activeBtn.value == null) {
    // clear params filter
    landing.api.params.where = null
  } else if (params) {
    landing.api.params.where = `this.status='AKTIF'`
  } else {
    landing.api.params.where = `this.status='NON AKTIF'`
  }

  apiTable.value.reload()
}

const landing = reactive({
  toolbar: [
    {
      action: 'Create',
      class: 'bg-green-600 text-white',
      click() {
        router.push(`${route.path}/create?action=Create&` + tsId)
      }
    }
  ],
  actions: [
    {
      icon: 'trash',
      class: 'bg-red-600 text-light-100',
      title: "Hapus",
      // show: () => store.user.data.username==='developer',
      click(row) {
        swal.fire({
          icon: 'warning',
          text: 'Hapus Data Terpilih?',
          confirmButtonText: 'Yes',
          showDenyButton: true,
        }).then(async (result) => {
          if (result.isConfirmed) {
            try {
              const dataURL = `${store.server.url_backend}/operation/${endpointApi}/${row.id}`
              isRequesting.value = true
              const res = await fetch(dataURL, {
                method: 'DELETE',
                headers: {
                  'Content-Type': 'Application/json',
                  Authorization: `${store.user.token_type} ${store.user.token}`
                }
              })
              if (!res.ok) {
                const resultJson = await res.json()
                throw (resultJson.message || "Failed when trying to remove data")
              }
              apiTable.value.reload()
              // const resultJson = await res.json()
            } catch (err) {
              isBadForm.value = true
              swal.fire({
                icon: 'error',
                text: err
              })
            }
            isRequesting.value = false
          }
        })
      }
    },
    {
      icon: 'eye',
      title: "Read",
      class: 'bg-green-600 text-light-100',
      // show: (row) => (currentMenu?.can_read)||store.user.data.username==='developer',
      click(row) {
        router.push(`${route.path}/${row.id}?` + tsId)
      }
    },
    {
      icon: 'edit',
      title: "Edit",
      class: 'bg-blue-600 text-light-100',
      // show: (row) => row['status'] == 'DRAFT',
      click(row) {
        router.push(`${route.path}/${row.id}?action=Edit&isKaryId=${row.m_kary_id}&` + tsId)
      }
    },
    {
      icon: 'location-arrow',
      title: "Post Data",
      class: 'bg-rose-700 rounded-lg text-white',
      show: (row) => row['status'] == 'DRAFT',
      async click(row) {
        swal.fire({
          icon: 'warning',
          text: 'Post Data?',
          iconColor: '#1469AE',
          confirmButtonColor: '#1469AE',
          showDenyButton: true
        }).then(async (res) => {
          if (res.isConfirmed) {
            try {
              const dataURL = `${store.server.url_backend}/operation/t_assessment_kary/postData`
              isRequesting.value = true
              const res = await fetch(dataURL, {
                method: 'POST',
                headers: {
                  'Content-Type': 'Application/json',
                  Authorization: `${store.user.token_type} ${store.user.token}`
                },
                body: JSON.stringify({ id: row.id })
              })
              if (!res.ok) {
                if ([400, 422, 500].includes(res.status)) {
                  const responseJson = await res.json()
                  formErrors.value = responseJson.errors || {}
                  throw (responseJson.message + " " + responseJson.data.errorText || "Failed when trying to post data")
                } else {
                  throw ("Failed when trying to post data")
                }
              }
              const responseJson = await res.json()
              swal.fire({
                icon: 'success',
                text: responseJson.message
              })
              // const resultJson = await res.json()
            } catch (err) {
              isBadForm.value = true
              swal.fire({
                icon: 'error',
                iconColor: '#1469AE',
                confirmButtonColor: '#1469AE',
                text: err
              })
            }
            isRequesting.value = false

            apiTable.value.reload()
          }
        })
      }
    },
    {
      icon: 'copy',
      title: "Copy",
      class: 'bg-gray-600 text-light-100',
      click(row) {
        router.push(`${route.path}/${row.id}?action=Copy&` + tsId)
      }
    }
  ],
  api: {
    url: `${store.server.url_backend}/operation/${endpointApi}`,
    headers: {
      'Content-Type': 'Application/json',
      authorization: `${store.user.token_type} ${store.user.token}`
    },
    params: computed(() => {
      const params = {
        kary_id: store.user.data.m_kary_id ?? 0,
        respo_id: data.respo_id || null,
        m_subcomp_id: data.subcomp_id || null,
        m_branch_id: data.branch_id || null,
        m_divisi_id: !isUserHC.value ? (data.divisi_id || null) : null,
        scopes: 'respo',
        join: true,
        transform: true,
        with: 'm_kary,m_kary.m_posisi,m_branch,m_divisi,t_jadwal_kerja_n',
        searchfield: 'start_date,status',
        order_by: 'id'
      }

      const where = []

      if (!isUserHC.value && data.divisi_id) {
        where.push(`this.m_divisi_id='${data.divisi_id}'`)
      }

      if (activeBtn.value === 1) {
        where.push(`this.status='AKTIF'`)
      } else if (activeBtn.value === 2) {
        where.push(`this.status='NON AKTIF'`)
      }

      if (where.length) {
        params.where = where.join(' AND ')
      }

      return params
    }),
    onsuccess(response) {
      response.page = response.current_page
      response.hasNext = response.has_next

      // Backend API doesn't eager load m_kary, so we fetch names manually in the background
      try {
        if (response.data && Array.isArray(response.data) && response.data.length > 0) {
          const ids = [...new Set((response.data || []).map(d => d.m_kary_id).filter(Boolean))]
          if (ids.length > 0) {
             const promises = (ids || []).map(id => 
               fetch(`${store.server.url_backend}/operation/m_kary/${id}?simplest=true`, {
                 headers: { Authorization: `${store.user.token_type} ${store.user.token}` }
               }).then(r => r.json())
             )
             
             Promise.all(promises).then(results => {
               const karyMap = {}
               results.forEach(res => {
                 if (res && res.data) {
                   karyMap[res.data.id] = res.data.nama_lengkap || res.data.nama_depan || '-'
                 }
               })
               
               // Mutating these objects triggers Vue's reactivity in the grid
               response.data.forEach(d => {
                 d.nama_lengkap = karyMap[d.m_kary_id] || '-'
               })
             }).catch(e => console.error('Fetch names error:', e))
          }
        }
      } catch (e) {
        console.error('Manual kary fetch error:', e)
      }

      return response
    }
  },
  columns: [{
    headerName: 'No',
    valueGetter: (params) => params.node.rowIndex + 1,
    width: 60,
    sortable: true,
    resizable: true,
    filter: true,
    cellClass: ['justify-center', 'bg-gray-50', 'border-r', '!border-gray-200']
  },
  {
    headerName: 'Nama',
    field: 'nama_lengkap',
    valueGetter: (p) => p.data?.['m_kary.nama_lengkap'] || p.data?.m_kary?.nama_lengkap || p.data?.nama_lengkap || p.data?.['karyawan.nama_lengkap'] || '-',
    filterValueGetter: (p) => p.data?.['m_kary.nama_lengkap'] || p.data?.m_kary?.nama_lengkap || p.data?.nama_lengkap || p.data?.['karyawan.nama_lengkap'] || '',
    filter: 'ColFilter',
    sortable: true,
    flex: 1,
    resizable: true,
    wrapText: true,
    cellClass: ['border-r', '!border-gray-200', 'justify-start']
  },
  {
    headerName: 'Cabang',
    field: 'm_branch.name',
    valueGetter: (p) => p.data?.['m_branch.name'] || p.data?.m_branch?.name || p.data?.branch_name || '-',
    filterValueGetter: (p) => p.data?.['m_branch.name'] || p.data?.m_branch?.name || p.data?.branch_name || '',
    filter: 'ColFilter',
    sortable: true,
    flex: 1,
    resizable: true,
    wrapText: true,
    cellClass: ['border-r', '!border-gray-200', 'justify-start']
  },
  {
    headerName: 'Posisi',
    field: 'm_posisi.name',
    valueGetter: (p) => p.data?.['m_posisi.name'] || p.data?.m_posisi?.name || p.data?.m_kary?.m_posisi?.name || '-',
    filterValueGetter: (p) => p.data?.['m_posisi.name'] || p.data?.m_posisi?.name || p.data?.m_kary?.m_posisi?.name || '',
    filter: 'ColFilter',
    sortable: true,
    flex: 1,
    resizable: true,
    wrapText: true,
    cellClass: ['border-r', '!border-gray-200', 'justify-start']
  },
  {
    headerName: 'Jadwal Kerja',
    field: 't_jadwal_kerja_n.keterangan',
    valueGetter: (p) => p.data?.['t_jadwal_kerja_n.keterangan'] || p.data?.t_jadwal_kerja_n?.keterangan || p.data?.['t_jadwal_kerja.keterangan'] || p.data?.t_jadwal_kerja?.keterangan || p.data?.t_jadwal_kerja_n?.desc || '-',
    filterValueGetter: (p) => p.data?.['t_jadwal_kerja_n.keterangan'] || p.data?.t_jadwal_kerja_n?.keterangan || p.data?.['t_jadwal_kerja.keterangan'] || p.data?.t_jadwal_kerja?.keterangan || p.data?.t_jadwal_kerja_n?.desc || '',
    filter: 'ColFilter',
    sortable: true,
    flex: 1,
    resizable: true,
    wrapText: true,
    cellClass: ['border-r', '!border-gray-200', 'justify-start']
  },
  {
    headerName: 'Tanggal',
    field: 'start_date',
    valueGetter: (p) => p.data?.start_date || p.data?.t_jadwal_kerja_n?.start_date || p.data?.['t_jadwal_kerja_n.start_date'] || p.data?.tanggal || '-',
    filterValueGetter: (p) => p.data?.start_date || p.data?.t_jadwal_kerja_n?.start_date || p.data?.['t_jadwal_kerja_n.start_date'] || p.data?.tanggal || '',
    filter: 'ColFilter',
    sortable: true,
    flex: 1,
    resizable: true,
    wrapText: true,
    cellClass: ['border-r', '!border-gray-200', 'justify-start']
  },
  {
    headerName: 'Status',
    field: 'status',
    sortable: true,
    resizable: true,
    wrapText: true,
    autoHeight: true,
    flex: 1,
    cellClass: ['border-r', '!border-gray-200', 'justify-center'],
    cellRenderer: (params) => {
      const status = params.data['status']?.toUpperCase();
      return status === 'AKTIF' || status === 'ACTIVE'
        ? `<span class="text-green-600 rounded-md text-xs font-medium px-4 py-1 inline-block capitalize">Active</span>`
        : status === 'NON AKTIF' || status === 'NON ACTIVE'
          ? `<span class="text-red-600 rounded-md text-xs font-medium px-4 py-1 inline-block capitalize">Non Active</span>`
          : `<span class="text-gray-600 rounded-md text-xs font-medium px-4 py-1 inline-block capitalize">Status Tidak Terdaftar</span>`;
    }
  }
  ]
})

let respoInterval = null
onMounted(() => {
  let lastRespo = localStorage.getItem('respo')
  respoInterval = setInterval(() => {
    const currentRespo = localStorage.getItem('respo')
    if (currentRespo !== lastRespo) {
      lastRespo = currentRespo
      reloadRespo()
      loadSummaryTanpaJadwal()
      apiTable.value?.reload()
    }
  }, 1000)
})

onBeforeUnmount(() => {
  if (respoInterval) {
    clearInterval(respoInterval)
  }
})

onActivated(() => {
  reloadRespo()
  loadSummaryTanpaJadwal()
  //  reload table api landing
  if (apiTable.value) {
    apiTable.value.reload()
  }
})

//  @endif -------------------------------------------------END
watchEffect(() => store.commit('set', ['isRequesting', isRequesting.value]))