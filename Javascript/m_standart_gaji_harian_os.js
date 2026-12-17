//   javascriptimport { useRouter, useRoute, RouterLink } from 'vue-router'
import { useRouter, useRoute, RouterLink } from 'vue-router'
import { ref, readonly, reactive, inject, onMounted, onBeforeMount, watchEffect, onActivated, computed } from 'vue'

const router = useRouter()
const route = useRoute()
const store = inject('store')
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

// ------------------------------ PERSIAPAN
const endpointApi = '/m_standart_gaji_harian'
onBeforeMount(() => {
  document.title = 'Master Gaji Harian'
})

//  @if( $id )------------------- VALUES FORM ! PENTING JANGAN DIHAPUS

let initialValues = {}
const changedValues = []

const values = reactive({
  is_active: true,
  check_late: true,
  check_absence: true,
  status: 'DRAFT',
  m_branch_id: null,
  //kode: null,
  //start_date: null, // Format tanggalnya dd/mm/yyyy
});

const canEdit = computed(() => {
  if (!actionText.value) return false
  const status = values.status ? values.status.toUpperCase() : 'DRAFT'
  return status === 'DRAFT' || status === 'REJECTED'
})

const editKemahalan = ref(false);
const editFungsional = ref(false);
const editJabatan = ref(false);


watchEffect(() => {
  if (isRead) {
    editKemahalan.value = true;
    editFungsional.value = true;
    editJabatan.value = true;
  }
});

watchEffect(() => {
  if (!editKemahalan.value) {
    values.tunjangan_kemahalan = null;
  }
});
watchEffect(() => {
  if (!editJabatan.value) {
    values.tunjangan_posisi = null;
  }
});

watchEffect(() => {
  if (!editFungsional.value) {
    values.tunjangan_fungsional = null;
  }
});



watchEffect(() => {
  if (values.start_date) {
    const [day, month, year] = values.start_date.split('/');

    // Jika values.kode memiliki format tahun diawal, hapus tahun terlebih dahulu
    // values.kode = values.kode?.replace(/^\d{4}-/, '') || '';

    // Pastikan tahun tidak ditambahkan lagi jika sudah ada dalam values.kode
    // values.kode = `${year}-${values.kode}`;
  }
});

// Mengawasi perubahan values.grading_id
watchEffect(() => {
  if (!values.grading_id) {
    //values.start_date = null;
    //values.kode = null;
    values.m_zona_id = null;
  }
});


// Computed property untuk format Rupiah
const formattedTotalGaji = computed(() => formatRupiah(values.totalGaji));
const formattedTotalTunjanganGaji = computed(() => formatRupiah(values.totalTunjanganGaji));
const formattedGrandTotal = computed(() => formatRupiah(values.grandTotal));

// Fungsi utilitas untuk format Rupiah
function formatRupiah(amount) {
  const formatter = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0, // Tidak menampilkan desimal
    maximumFractionDigits: 0, // Tidak menampilkan desimal
  });
  return formatter.format(amount);
}
// END SUMMARY

let timeoutId = null;
let isDataFetched = false;

const apiKary = computed(() => {
  const params = {
    kary_id: store.user.data?.m_kary_id ?? 0,
    scopes: 'os,respo',
    join: true,
    transform: true,
  }

  const where = []

  if (values.m_subcomp_id != null) {
    params.m_subcomp_id = values.m_subcomp_id
    where.push(`this.m_subcomp_id = ${values.m_subcomp_id}`)
  }

  if (values.m_branch_id != null) {
    params.m_branch_id = values.m_branch_id
    where.push(`this.m_branch_id = ${values.m_branch_id}`)
  }

  if (where.length) {
    params.where = where.join(' AND ')
  }

  return {
    url: `${store.server.url_backend}/operation/m_kary`,
    headers: {
      'Content-Type': 'application/json',
      Authorization: `${store.user.token_type} ${store.user.token}`,
    },
    params,
    onsuccess(response) {
      response.page = response.current_page;
      response.hasNext = response.has_next;
      return response;
    }
  }
})

watchEffect(() => {
  const modeBaca = actionText.value === 'Edit' ? false : isRead;

  if (modeBaca) {
    return;
  }
  const { gaji_pokok, tunjangan_produktifitas, tunjangan_transport } = values;
  if (gaji_pokok && tunjangan_produktifitas && tunjangan_transport) {
    const totalNominal = gaji_pokok + tunjangan_produktifitas + tunjangan_transport;
    // console.log(`Total Nominal: ${totalNominal}`);
    if (timeoutId) clearTimeout(timeoutId);
  }
});


async function updateWaifu(grading_id) {
  if (!grading_id || !grading_id.id) {
    isDataFetched = false;
    values.gaji_pokok = null;
    values.tunjangan_produktifitas = null;
    values.tunjangan_transport = null;
    values.take_home_pay = null
    //values.kode = '';
    return;
  }

  try {
    console.log('CEK ID', grading_id.id);
    const megumi = grading_id.id;
    const dataURL = `${store.server.url_backend}/operation/m_grade/${megumi}`;
    isRequesting.value = true;

    const params = { simplest: true };
    const fixedParams = new URLSearchParams(params);
    const res = await fetch(dataURL + '?' + fixedParams, {
      headers: {
        'Content-Type': 'Application/json',
        Authorization: `${store.user.token_type} ${store.user.token}`,
      },
    });

    if (!res.ok) {
      throw new Error('Failed when trying to read data');
    }

    const resultJson = await res.json();
    const initialValues = resultJson.data;
    console.log('cek kode', initialValues.code);

    values.take_home_pay = initialValues.max || 0

    if (initialValues?.max) {
      const totalMax = parseFloat(initialValues.max);
      if (!isNaN(totalMax)) {
        values.gaji_pokok = Math.floor(totalMax * 0.75);
        values.tunjangan_produktifitas = Math.floor(totalMax * 0.15);
        values.tunjangan_transport = Math.floor(totalMax * 0.10);
        console.log('Gaji Pokok:', values.gaji_pokok);
        console.log('Tunjangan Produktifitas:', values.tunjangan_produktifitas);
        console.log('Tunjangan Transport:', values.tunjangan_transport);
      }
    }

    if (initialValues) {
      Object.keys(initialValues).forEach((key) => {
        values[key] = initialValues[key];
      });
    }


    isDataFetched = true;
  } catch (err) {
    console.error('Error in updateWaifu:', err.message);
    isBadForm.value = true;
    swal
      .fire({
        icon: 'error',
        text: err.message || 'Terjadi kesalahan',
        allowOutsideClick: false,
        confirmButtonText: 'Kembali',
      })
      .then(() => {
        router.back();
      });
  } finally {
    isRequesting.value = false;
  }
}

onBeforeMount(async () => {

  if (localStorage.getItem('respo')) {
    const respoValues = await JSON.parse(localStorage.getItem('respo'))
    console.log('ini respo', respoValues)
    values.m_comp_id = respoValues.m_comp_id
    values.m_subcomp_id = respoValues.m_subcomp_id
    values.m_branch_id = respoValues.m_branch_id
  }

  values.direktorat = store.user.data?.direktorat

  if (isRead && currentMenu?.can_read) {
    //  READ DATA
    try {
      const editedId = route.params.id
      const dataURL = `${store.server.url_backend}/operation${endpointApi}/${editedId}`
      isRequesting.value = true

      const params = { join: false, transform: false }
      const fixedParams = new URLSearchParams(params)
      const res = await fetch(dataURL + '?' + fixedParams, {
        headers: {
          'Content-Type': 'Application/json',
          Authorization: `${store.user.token_type} ${store.user.token}`
        },
      })
      if (!res.ok) throw new Error("Failed when trying to read data")
      const resultJson = await res.json()
      initialValues = resultJson.data
      initialValues.take_home_pay = initialValues.gaji_pokok

      //initialValues.gaji_pokok=initialValues.is_active?1:0
      initialValues.m_standart_gaji_harian_d?.forEach((items) => {
        items.__id = ++_id
        items.is_insert = false
        detailArr.value = [items, ...detailArr.value]
      })
    } catch (err) {
      isBadForm.value = true
      swal.fire({
        icon: 'error',
        text: err,
        allowOutsideClick: false,
        confirmButtonText: 'Kembali',
      }).then(() => {
        router.back()
      })
    }
    isRequesting.value = false
  }

  for (const key in initialValues) {
    values[key] = initialValues[key]
  }
})

let _id = 0
const detailArr = ref([]);

const addDetail = () => {
  const tempItem = { is_insert: false };
  detailArr.value = [...detailArr.value, tempItem];
};

const onRetotal = (dArr) => {
  if (dArr) {
    detailArr.value = dArr

  }
}

function onDetailAdd(rows) {
  const data = [...detailArr.value]
  rows.forEach(row => {
    data.push(row)
  })
  //tableKey.value++
  onRetotal(data)
}


const removeDetail = (index) => {
  detailArr.value.splice(index, 1);
};

function onBack() {
  let isChanged = false
  for (const key in initialValues) {
    if (values[key] !== initialValues[key]) {
      isChanged = true
      break;
    }
  }

  if (!isChanged) {
    router.replace('/' + modulPath)
    return
  }

  router.replace('/' + modulPath)

}

function onReset() {
  swal.fire({
    icon: 'warning',
    text: 'Reset this form data?',
    showDenyButton: true
  }).then((res) => {
    if (res.isConfirmed) {
      for (const key in initialValues) {
        values[key] = initialValues[key]
      }
    }
  })
}

async function validateDetailArr() {
  let next = true;
  // if(values.gaji_pokok===0){
  //   swal.fire({
  //     icon: 'warning',
  //     text: `Gaji pokok harus diisi`
  //   })
  //   return false
  // }
  detailArr.value.forEach((item, i) => {
    if (!item.komponen_id) {
      swal.fire({
        icon: 'warning',
        text: `Baris ${i + 1}, Lengkapi kolom Komponen`
      })
      next = false
      return
    }
    if (!item.faktor) {
      swal.fire({
        icon: 'warning',
        text: `Baris ${i + 1}, Lengkapi kolom Faktor`
      })
      next = false
      return
    }
    if (!item.nilai) {
      swal.fire({
        icon: 'warning',
        text: `Baris ${i + 1}, Lengkapi kolom Nilai`
      })
      next = false
      return
    }
    if (!item.periode) {
      swal.fire({
        icon: 'warning',
        text: `Baris ${i + 1}, Lengkapi kolom Periode`
      })
      next = false
      return
    }
  })

  return next
}

async function onSave() {
  //values.tags = JSON.stringify(values.tags)
  try {
    // values.is_active=(values.is_active===true)?1:0
    let isNext = true;

    isNext = await validateDetailArr();
    if (!isNext) return;
    values.m_standart_gaji_harian_d = detailArr.value
    const isCreating = ['Create', 'Copy', 'Tambah'].includes(actionText.value)
    const dataURL = `${store.server.url_backend}/operation${endpointApi}${isCreating ? '' : ('/' + route.params.id)}`
    isRequesting.value = true
    const res = await fetch(dataURL, {
      method: isCreating ? 'POST' : 'PUT',
      headers: {
        'Content-Type': 'Application/json',
        Authorization: `${store.user.token_type} ${store.user.token}`
      },
      body: JSON.stringify({
        ...values,
        is_active: values.is_active ? 1 : 0,
        check_late: values.check_late ? 1 : 0,
        gaji_pokok: values.take_home_pay
      })
    })
    if (!res.ok) {
      if ([400, 422].includes(res.status)) {
        const responseJson = await res.json()
        formErrors.value = responseJson.errors || {}
        throw (responseJson.errors.length ? responseJson.errors[0] : responseJson.message || "Failed when trying to post data")
      } else {
        throw ("Failed when trying to post data")
      }
    }
    router.replace('/' + modulPath + '?reload=' + (Date.parse(new Date())))
  } catch (err) {
    isBadForm.value = true
    swal.fire({
      icon: 'error',
      text: err
    })
  }
  isRequesting.value = false
}

//  @else----------------------- LANDING


const activeBtn = ref()
let data = reactive({})
const page = ref(1)

onBeforeMount(async () => {
  if (localStorage.getItem('respo')) {
    const respoValues = await JSON.parse(localStorage.getItem('respo'))
    console.log('ini respo coi', respoValues.m_subcomp_id)
    data.subcomp_id = respoValues.m_subcomp_id
    data.branch_id = respoValues.m_branch_id
  }
  console.log('jarwok', data.subcomp_id)
})


const onSendApproval = async () => {
  if (!values.id) {
    swal.fire({
      icon: 'warning',
      text: 'Harap simpan data terlebih dahulu sebelum mengajukan approval!',
    })
    return
  }

  const confirm = await swal.fire({
    title: 'Konfirmasi Pengajuan Approval',
    text: 'Apakah Anda yakin ingin mengajukan Standar Gaji Harian OS ini ke HC Cabang?',
    icon: 'question',
    showCancelButton: true,
    confirmButtonText: 'Ya, Ajukan!',
    cancelButtonText: 'Batal',
    confirmButtonColor: '#2563eb'
  })

  if (!confirm.isConfirmed) return

  isRequesting.value = true
  try {
    const res = await fetch(`${store.server.url_backend}/operation${endpointApi}/send_approval?id=${values.id}`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `${store.user.token_type} ${store.user.token}`
      }
    })
    const result = await res.json()
    if (!res.ok) {
      throw new Error(result.message || 'Gagal mengajukan approval')
    }
    await swal.fire({
      icon: 'success',
      title: 'Berhasil!',
      text: 'Standar gaji berhasil diajukan ke HC Cabang.',
    })
    values.status = 'IN_APPROVAL'
    router.push(`${route.path}?` + tsId)
  } catch (err) {
    swal.fire({
      icon: 'error',
      title: 'Gagal',
      text: err?.message || err,
    })
  } finally {
    isRequesting.value = false
  }
}

const statusFilter = ref(null)

function filterShowData(params, noBtn) {
  if (activeBtn.value === noBtn) {
    activeBtn.value = null
  } else {
    activeBtn.value = noBtn
  }

  if (activeBtn.value == null) {
    statusFilter.value = null
  } else if (params) {
    statusFilter.value = `this.is_active=true`
  } else {
    statusFilter.value = `this.is_active=false`
  }

  apiTable.value.reload()
}


const landing = reactive({
  actions: [
    {
      icon: 'trash',
      class: 'bg-red-600 text-light-100',
      title: "Hapus",
      show: (row) => currentMenu?.can_delete && (!row.status || row.status.toUpperCase() === 'DRAFT' || row.status.toUpperCase() === 'REJECTED'),
      click(row) {
        swal.fire({
          icon: 'warning',
          text: 'Hapus Data Terpilih?',
          confirmButtonText: 'Yes',
          showDenyButton: true,
        }).then(async (result) => {
          if (result.isConfirmed) {
            try {
              const dataURL = `${store.server.url_backend}/operation${endpointApi}/${row.id}`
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
      show: (row) => (currentMenu?.can_read),
      // show: (row) => (currentMenu?.can_read)||store.user.data.username==='developer',
      click(row) {
        router.push(`${route.path}/${row.id}?` + tsId)
      }
    },
    {
      icon: 'edit',
      title: "Edit",
      class: 'bg-blue-600 text-light-100',
      show: (row) =>
        currentMenu?.can_update === true && (!row.status || row.status.toUpperCase() === 'DRAFT' || row.status.toUpperCase() === 'REJECTED'),
      click(row) {
        router.push(`${route.path}/${row.id}?action=Edit&` + tsId)
      }
    },
    {
      icon: 'copy',
      title: "Copy",
      class: 'bg-gray-600 text-light-100',
      show: (row) => currentMenu?.can_create === true,
      // show: (row) => currentMenu?.can_create === true && row.status?.toUpperCase() === 'DRAFT',
      click(row) {
        router.push(`${route.path}/${row.id}?action=Copy&` + tsId)
      }
    }
  ],
  api: {
    // url: `${store.server.url_backend}/operation${endpointApi}`,
    url: currentMenu?.can_read
      ? `${store.server.url_backend}/operation${endpointApi}`
      : '',
    headers: {
      'Content-Type': 'Application/json',
      authorization: `${store.user.token_type} ${store.user.token}`
    },
    params: computed(() => {
      const params = {
        page: page.value,
        paginate: 40,
        scopes:'os',
        kary_id: store.user.data.m_kary_id ?? 0,
        join: true,
        transform: true,
      }

      const where = []

      if (data.subcomp_id != null) {
        params.m_subcomp_id = data.subcomp_id
        where.push(`m_kary.m_subcomp_id = ${data.subcomp_id}`)
      }

      if (data.branch_id != null) {
        params.m_branch_id = data.branch_id
        where.push(`m_kary.m_branch_id = ${data.branch_id}`)
      }

      if (statusFilter.value) {
        where.push(statusFilter.value)
      }

      if (where.length) {
        params.where = where.join(' AND ')
      }

      return params
    }),
    onsuccess(response) {
      response.page = response.current_page
      response.hasNext = response.has_next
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
    headerName: "Kode",
    field: 'kode',
    filter: true,
    sortable: true,
    flex: 1,
    filter: 'ColFilter',
    resizable: true,
    cellClass: ['border-r', '!border-gray-200', 'justify-start']
  },
  {
    headerName: "Start Date",
    field: 'start_date',
    filter: true,
    sortable: true,
    filter: 'ColFilter',
    resizable: true,
    flex: 1,
    cellClass: ['border-r', '!border-gray-200', 'justify-start']
  },
  {
    headerName: "Karyawan",
    field: 'm_kary.nama_lengkap',
    filter: true,
    sortable: true,
    filter: 'ColFilter',
    resizable: true,
    flex: 1,
    cellClass: ['border-r', '!border-gray-200', 'justify-start']
  },
  {
    headerName: "Gaji Harian",
    field: 'gaji_pokok_formatted',
    filter: true,
    sortable: true,
    filter: 'ColFilter',
    resizable: true,
    flex: 1,
    cellClass: ['border-r', '!border-gray-200', 'justify-start']
  },
  {
    headerName: "Status",
    field: 'status',
    filter: true,
    sortable: true,
    filter: 'ColFilter',
    resizable: true,
    width: 140,
    cellClass: ['border-r', '!border-gray-200', 'justify-center'],
    cellRenderer: (p) => {
      const st = p.value ? p.value.toUpperCase() : 'DRAFT'
      let badgeClass = 'bg-gray-100 text-gray-700 border-gray-300'
      if (st === 'POSTED') badgeClass = 'bg-green-100 text-green-700 border-green-300 font-semibold'
      else if (st === 'IN_APPROVAL' || st === 'IN APPROVAL') badgeClass = 'bg-blue-100 text-blue-700 border-blue-300'
      else if (st === 'REJECTED') badgeClass = 'bg-red-100 text-red-700 border-red-300'
      return `<span class="px-2.5 py-0.5 rounded-full text-xs border ${badgeClass}">${st}</span>`
    }
  },
  ]
})

onActivated(() => {
  //  reload table api landing
  if (apiTable.value) {
    if (route.query.reload) {
      apiTable.value.reload()
    }
  }
})

async function downloadTemplateGaji() {
  try {
    isRequesting.value = true
    const headers = { Authorization: `${store.user.token_type} ${store.user.token}` }
    let res = await fetch(`${store.server.url_backend}/operation${endpointApi}/download_template_harian?mode=os`, { headers }).catch(() => null)
    if (!res || !res.ok) {
      res = await fetch(`${store.server.url_backend}/public${endpointApi}/download_template_harian?mode=os`).catch(() => null)
    }
    if (res && res.ok) {
      const blob = await res.blob()
      const disposition = res.headers.get('content-disposition') || ''
      const match = disposition.match(/filename="?([^"]+)"?/i)
      const filename = match ? match[1] : 'Format_Import_Master_Gaji_Harian_OS.xlsx'
      const url = window.URL.createObjectURL(blob)
      const a = document.createElement('a')
      a.href = url
      a.download = filename
      document.body.appendChild(a)
      a.click()
      a.remove()
      window.URL.revokeObjectURL(url)
      return
    }
  } catch (e) {
  } finally {
    isRequesting.value = false
  }

  const csvHeaders = [
    'NIK / Kode Karyawan', 'Nama Karyawan', 'Tanggal Mulai (YYYY-MM-DD)',
    'Gaji Harian', 'Total Jam Kerja', 'Cek Terlambat (YA/TIDAK)', 'Keterangan'
  ]
  const today = new Date().toISOString().slice(0, 10)
  const sample = ['3515010101990001', 'Contoh Karyawan OS', today, 150000, 8, 'YA', 'Import gaji harian OS']
  const csvContent = '\uFEFF' + [csvHeaders.join(','), sample.join(',')].join('\r\n')
  const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' })
  const url = window.URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = 'Format_Import_Master_Gaji_Harian_OS.csv'
  document.body.appendChild(a)
  a.click()
  a.remove()
  window.URL.revokeObjectURL(url)
}

function triggerUploadGajiExcel() {
  const fileInput = document.createElement('input')
  fileInput.type = 'file'
  fileInput.accept = '.xlsx,.xls,.csv'
  fileInput.style.display = 'none'
  fileInput.addEventListener('change', handleUploadGajiExcel)
  fileInput.click()
}

async function handleUploadGajiExcel(event) {
  const file = event.target?.files?.[0]
  if (!file) return

  const ext = (file.name.split('.').pop() || '').toLowerCase()
  if (!['xlsx', 'xls', 'csv'].includes(ext)) {
    swal.fire({ icon: 'error', text: 'Format file harus .xlsx, .xls, atau .csv.' })
    return
  }

  try {
    isRequesting.value = true
    const formData = new FormData()
    formData.append('file', file)
    formData.append('mode', 'os')
    try {
      const r = JSON.parse(localStorage.getItem('respo') || '{}')
      if (r.id || r.m_respo_id) formData.append('respo_id', r.id ?? r.m_respo_id)
      const bId = Array.isArray(r.m_branch_id) ? r.m_branch_id[0] : r.m_branch_id
      if (bId) formData.append('branch_id', bId)
    } catch (e) {}

    const res = await fetch(`${store.server.url_backend}/operation${endpointApi}/upload_harian_excel`, {
      method: 'POST',
      headers: { Authorization: `${store.user.token_type} ${store.user.token}` },
      body: formData
    })
    const json = await res.json().catch(() => ({}))
    if (!res.ok) {
      const detail = Array.isArray(json.errors) && json.errors.length
        ? json.errors.slice(0, 10).join('<br>')
        : (json.message || 'Gagal mengunggah file Excel.')
      swal.fire({ icon: 'error', title: 'Gagal Import', html: detail })
      return
    }
    swal.fire({ icon: 'success', text: json.message || 'Berhasil mengimpor data gaji harian OS.' })
    apiTable.value?.reload()
  } catch (err) {
    swal.fire({ icon: 'error', text: err?.message || 'Gagal mengunggah file Excel.' })
  } finally {
    isRequesting.value = false
  }
}

//  @endif -------------------------------------------------END
watchEffect(() => store.commit('set', ['isRequesting', isRequesting.value]))