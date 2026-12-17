import { useRouter, useRoute, RouterLink } from 'vue-router'
import { ref, computed, readonly, reactive, inject, onMounted, onBeforeMount, onBeforeUnmount, watchEffect, onActivated, watch } from 'vue'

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
const formErrorsDetail = ref({})
const formErrorsDetailBarang = ref({})
const tableKey = ref(0)
const tableKeyBarang = ref(0)
var activeTabIndex = ref(0)
let modalOpen = ref(false)
let modalOpenHistory = ref(false)
let modalOpenHistoryStock = ref(false)
let modalOpenShipping = ref(false)
const tsId = `ts=` + (Date.parse(new Date()))
const is_approval = route.query.is_approval ? true : false
let isApproved = ref(false)
let isFinish = ref(false)
let dataLog = reactive({ items: [] })
let activeBtn = ref(null)

// ------------------------------ PERSIAPAN
const endpointApi = '/t_rencana_perdin'
onBeforeMount(() => {
  document.title = is_approval ? 'Approval Rencana Perdin' : ' Rencana Perdin'
})

//  @if( $id )------------------- VALUES FORM ! PENTING JANGAN DIHAPUS
// HOT KEY
onMounted(() => {
  window.addEventListener('keydown', handleKeyDown);
})
onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleKeyDown);
})

const handleKeyDown = (event) => {
  console.log(event)
  if (event?.ctrlKey && event?.key === 's' && actionText.value) {
    event.preventDefault(); // Prevent the default behavior (e.g., saving the page)
    onSave();
  }
}


let initialValues = {}
const changedValues = []

const values = reactive({
  status: 'DRAFT',
})

const detailArr = ref([])
function onDetailAdd(e) {
  detailArr.value.push({})
}
const removeDetail = (index) => {
  detailArr.value.splice(index, 1)
}

watchEffect(() => {
  detailArr.value.forEach(item => {
    item.amt = parseFloat(((item.qty ?? 0) * (item.price ?? 0)).toFixed(2))
  })
})

watch(() => [values.t_perdin_id, values.m_kary_id], async ([newPerdin, newKary]) => {
  if (newPerdin && newKary && actionText.value === 'Tambah') {
    isRequesting.value = true;
    try {
      const resPerdin = await fetch(`${store.server.url_backend}/operation/t_perdin/${newPerdin}?simplest=true`, {
        headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}` }
      })
      const dataPerdin = await resPerdin.json()

      const resKary = await fetch(`${store.server.url_backend}/operation/m_kary/${newKary}?simplest=true`, {
        headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}` }
      })
      const dataKary = await resKary.json()

      if (dataPerdin.data && dataKary.data) {
        const payload = {
          kota_id: dataPerdin.data.kota_id || dataPerdin.data['t_perdin.kota_id'] || dataPerdin.data.m_kota_id,
          provinsi_id: dataPerdin.data.provinsi_id || dataPerdin.data['t_perdin.provinsi_id'] || dataPerdin.data.m_provinsi_id,
          posisi_id: dataKary.data.m_posisi_id || dataKary.data['m_kary.m_posisi_id']
        }

        const resTarif = await fetch(`${store.server.url_backend}/operation/t_rencana_perdin/generateTarif`, {
          method: 'POST',
          headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}` },
          body: JSON.stringify(payload)
        })
        const resultTarif = await resTarif.json()
        if (resultTarif.data && resultTarif.data.length > 0) {
          detailArr.value = resultTarif.data
        } else {
          detailArr.value = []
          swal.fire({
            icon: 'info',
            text: 'Tarif perdin belum tersedia untuk level posisi karyawan ini di kota tujuan.',
          });
        }
      }
    } catch (e) {
      console.log(e)
    }
    isRequesting.value = false;
  }
})

onBeforeMount(async () => {
  // onReset()
  if (isRead) {
    //  READ DATA
    try {
      let dataURL = ''
      let dataURLAprv = ''
      let resAprv = ''
      if (route.query.is_approval) {
        dataURLAprv = `${store.server.url_backend}/operation${endpointApi}/app_detail?id=${route.params.id}`;
        isRequesting.value = true
        const apiApp = await fetch(dataURLAprv, {
          headers: {
            'Content-Type': 'Application/json',
            Authorization: `${store.user.token_type} ${store.user.token}`
          },
        })
        const resultJson = await apiApp.json()
        //console.log(resultJson.data)
        const apiTrx = await fetch(`${store.server.url_backend}/operation${endpointApi}/${resultJson.data.approval.trx_id}`, {
          headers: {
            'Content-Type': 'Application/json',
            Authorization: `${store.user.token_type} ${store.user.token}`
          },
        })
        if (!apiTrx.ok || !apiApp.ok) throw new Error("Failed when trying to read data")
        const resultTrxJson = await apiTrx.json()
        values.interval = resultJson?.data.approval
        values.approval = resultJson?.data.approval
        values.trx = resultJson?.data.trx
        values.datalog = resultJson?.data.approval_log
        initialValues = resultTrxJson.data



        detailArr.value = initialValues.t_rencana_perdin_det?.map((dt) => ({
          ...dt,
        })) || []


        // logic finish & Approved data
        isApproved.value = resultTrxJson?.data?.cuti_status == 'APPROVED' ? true : false
        isFinish.value = resultJson?.data?.approval?.tahap_saat_ini == resultJson?.data?.approval?.tahap_total ? true : false
      } else {
        const editedId = route.params.id
        const dataURL = `${store.server.url_backend}/operation${endpointApi}/${editedId}`
        isRequesting.value = true

        const params = { join: true, transform: true }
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

        if (initialValues['status']) {
          values.status_name = initialValues['status']
        }
        if (actionText.value?.toLowerCase() === 'copy' && initialValues.id) {
          delete initialValues.id, delete initialValues.no, delete initialValues.date, delete initialValues.status
        }

        // Menambahkan Data Ke Array

        initialValues.t_rencana_perdin_det?.forEach((items) => {
          if (actionText.value?.toLowerCase() === 'copy' && items.id) {
            delete items.id, delete items.no
          }

          detailArr.value = [items, ...detailArr.value]
        })

        // initialValues.t_rencana_perdin_det?.forEach((items)=>{  
        //   if(actionText.value?.toLowerCase() === 'copy' && items.id){
        //     delete items.id
        //   }                
        //   detailArrPengambilan.value = [items, ...detailArrPengambilan.value]
        // })
        // if(!initialValues.sopir_id){
        //   initialValues.flag='customer'
        // }

        // initialValues.t_rencana_perdin_det.forEach((dt) => {
        //   console.log('cek 3', dt.vi.qty_2_stock)
        //   console.log(dt)
        // })


        detailArr.value = initialValues.t_rencana_perdin_det?.map((dt) => ({
          ...dt,
        })) || []

        console.log(initialValues.t_rencana_perdin_det)
      }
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

  // if(['Create','Copy','Tambah'].includes(actionText.value)){
  //   try{
  //     const dataURL = `${store.server.url_backend}/operation/m_general`
  //     const params = { simplest:true,
  //                   transform:false,
  //                   join:false,
  //                   where:`this.group='STATUS DELIVERY PLAN' and this.key1='DRAFT' and this.is_active=true` }
  //     const fixedParams = new URLSearchParams(params)
  //     const res = await fetch(dataURL + '?' + fixedParams, {
  //       headers: {
  //       'Content-Type': 'Application/json',
  //       Authorization: `${store.user.token_type} ${store.user.token}`
  //       }
  //     })
  //     const resultJson =await res.json();
  //     if(resultJson.data){
  //       values.status_id=resultJson.data[0].id
  //       values.status_name=resultJson.data[0].value1
  //       values['status.key1']=resultJson.data[0].key1
  //     }

  //   }catch(err){
  //     console.log(err)
  //   }
  // }
})

function onBack() {
  let isChanged = false
  for (const key in initialValues) {
    if (values[key] !== initialValues[key]) {
      isChanged = true
      break;
    }
  }

  if (!isChanged || !actionText.value) {
    router.replace('/' + modulPath)
    return
  }

  swal.fire({
    icon: 'warning',
    text: 'Buang semua perubahan dan kembali ke list data?',
    showDenyButton: true
  }).then((res) => {
    if (res.isConfirmed) {
      router.replace('/' + modulPath)
    }
  })
}

const onReset = async (alert = false) => {
  let next = false;
  if (alert) {
    swal.fire({
      icon: 'warning',
      text: 'Anda yakin akan mereset data ini?',
      showDenyButton: true
    }).then((res) => {
      if (res.isConfirmed) {
        const isCopyMode = route.query.action === "Copy";

        if (isCopyMode) {
          detailArr.value = [];
          for (const key in values) {
            delete values[key];
          }
        } else if (isRead) {
          detailArr.value = initialValues.t_rencana_perdin_det.map((dt) => ({
            ...dt,
          }));

          for (const key in initialValues) {
            values[key] = initialValues[key];
          }
        } else {
          detailArr.value = detailArr.value.map((dt) => ({
            ...dt,
          }));

          tableKey.value++;
          tableKeyBarang.value++;

          for (const key in values) {
            delete values[key];
          }

          defaultValues();
        }
      }
    });
  }

  setTimeout(() => {
    if (route.query.action !== "Copy") {
      defaultValues();
    }
  }, 100);
};

async function onSave() {

  if (!values.t_perdin_id) {
    swal.fire({
      icon: 'warning',
      text: 'Silakan pilih Perjalanan Dinas terlebih dahulu.',
    });
    return;
  }

  if (detailArr.value.length === 0) {
    swal.fire({
      icon: 'warning',
      text: 'Data detail tidak boleh kosong. Silakan tambahkan detail terlebih dahulu.',
    });
    return;
  }

  try {
    const isCreating = ['Create', 'Copy', 'Tambah'].includes(actionText.value);
    const dataURL = `${store.server.url_backend}/operation${endpointApi}${isCreating ? '' : ('/' + route.params.id)}`;
    isRequesting.value = true;
    values.t_rencana_perdin_det = detailArr.value.map(item => {
      const clean = { ...item };
      if (isCreating || clean.m_tarif_perdin_id) {
        delete clean.id;
      }
      clean.jumlah = Number(clean.jumlah || 1);
      clean.nominal = Number(clean.nominal || 0);
      clean.total = Number(clean.total || (clean.nominal * clean.jumlah));
      return clean;
    });
    if (isCreating) {
      values.no = "1"
      values.currency_id = "1"
    }


    // if (qty_stock - qty < 0) {
    //   swal.fire({
    //     icon: 'warning',
    //     text: 'Stok tidak mencukupi untuk jumlah yang dimasukkan. Silakan kurangi jumlah atau periksa stok terlebih dahulu.',
    //   });
    // }

    //values.is_active = values.is_active ? 1 : 
    const res = await fetch(dataURL, {
      method: isCreating ? 'POST' : 'PUT',
      headers: {
        'Content-Type': 'Application/json',
        Authorization: `${store.user.token_type} ${store.user.token}`
      },
      body: JSON.stringify(values)
    });
    if (!res.ok) {
      if ([400, 422].includes(res.status)) {
        const responseJson = await res.json();
        formErrors.value = responseJson.errors || {};
        throw (responseJson.errors.length ? responseJson.errors[0] : responseJson.message || "Failed when trying to post data");
      } else {
        throw ("Failed when trying to post data");
      }
    }
    router.replace('/' + modulPath + '?reload=' + (Date.parse(new Date())));
  } catch (err) {
    isBadForm.value = true;
    swal.fire({
      icon: 'error',
      text: err
    });
  }
  isRequesting.value = false;
}


async function onPost() {
  //values.tags = JSON.stringify(values.tags)
  try {
    const dataURL = `${store.server.url_backend}/operation${endpointApi}/post`;
    isRequesting.value = true;

    const res = await fetch(dataURL, {
      method: 'POST',
      headers: {
        'Content-Type': 'Application/json',
        Authorization: `${store.user.token_type} ${store.user.token}`
      },
      body: JSON.stringify({ id: values.id })
    });
    if (!res.ok) {
      if ([400, 422].includes(res.status)) {
        const responseJson = await res.json();
        formErrors.value = responseJson.errors || {};
        throw (responseJson.errors.length ? responseJson.errors[0] : responseJson.message || "Oops, sesuatu yang salah terjadi. Coba kembali nanti.");
      } else {
        throw ("Oops, sesuatu yang salah terjadi. Coba kembali nanti.");
      }
    }
    router.replace('/' + modulPath + '?reload=' + (Date.parse(new Date())));
  } catch (err) {
    isBadForm.value = true;
    swal.fire({
      icon: 'warning',
      text: err
    });
  }
  isRequesting.value = false;
}


function onProcess(typePar) {
  let next = true
  // if(typePar?.toLowerCase() === 'revise' ||typePar?.toLowerCase() === 'reject'){
  //   if(!values.note_approval){
  //     swal.fire({
  //         icon: 'warning',
  //         text: `Catatan approval diperlukan!`
  //       })
  //       next = false
  //       return
  //   }
  // }
  const requiredTypes = ['revise', 'reject'];

  if (requiredTypes.includes(typePar?.toLowerCase())) {
    if (!values.note_approval) {
      swal.fire({
        icon: 'warning',
        text: 'Catatan approval diperlukan!'
      });
      next = false;
      return;
    }
  }



  if (!next) return

  const payload = {
    id: route.params.id,
    type: typePar?.toUpperCase() === 'APPROVE' ? 'APPROVED' : (typePar?.toUpperCase() === 'REJECT' ? 'REJECTED' : (typePar?.toUpperCase() === 'REVISE' ? 'REVISED' : typePar)),
    note: values.note_approval || values.note || (typePar?.toLowerCase() === 'approve' || typePar?.toUpperCase() === 'APPROVED' ? 'Approved' : '-'),
  };
  // if(!payload.note) {
  //   swal.fire({
  //     icon: 'warning',
  //     text: "Catatan wajib diisi",
  //   });
  //   return  
  // }


  swal.fire({
    icon: 'warning',
    text: typePar === 'REVISE' ? 'Revised data?' : (typePar === 'REJECT' ? 'Rejected data?' : 'Approved data?'),
    showDenyButton: true,
  }).then(async (res) => {
    if (res.isConfirmed) {
      try {
        const dataURL = `${store.server.url_backend}/operation${endpointApi}/progress`;
        isRequesting.value = true;
        const res = await fetch(dataURL, {
          method: 'POST',
          headers: {
            'Content-Type': 'Application/json',
            Authorization: `${store.user.token_type} ${store.user.token}`,
          },
          body: JSON.stringify(payload),

        });
        if (!res.ok) {
          const responseJson = await res.json();
          if ([400, 422, 500].includes(res.status)) {
            formErrors.value = responseJson.errors || {};
            if (res.status === 422) {
              throw new Error(responseJson.message + " Pastikan anda sudah mengisi semua kolom dengan tanda bintang merah");
            }
            throw new Error(responseJson.message || "Failed when trying to post data");
          } else {
            throw new Error("Failed when trying to post data");
          }
        } else {
          // Success case
          swal.fire({
            icon: 'success',
            text: 'Proses berhasil',
          });
          router.replace('/notification?reload=true');
        }
      } catch (err) {
        isBadForm.value = true;
        swal.fire({
          icon: 'warning',
          text: err || 'Failed when trying to post data',
        });
      } finally {
        isRequesting.value = false;
      }
    }
  });
}

function openModal(id) {
  dataLog.items = []
  modalOpen.value = true
  loadLog(id)
  console.log(modalOpen.value)
}

function closeModal(i) {
  dataLog.items = []
  modalOpen.value = false
}

async function loadLog(id) {
  const url = `${store.server.url_backend}/operation/t_rencana_perdin/app_log?id=${initialValues.id}`
  const res = await fetch(url, {
    headers: {
      'Content-Type': 'Application/json',
      Authorization: `${store.user.token_type} ${store.user.token}`
    },
  })
  if (!res.ok) throw new Error("Failed when trying to read data")
  const result = await res.json()
  dataLog.items = result
}


//  @else----------------------- LANDING

function openCreatePopUp(id) {
  modalOpenCreate.value = true
}

function closeCreatePopUp(i) {
  modalOpenCreate.value = false
}

function openModal(id) {
  dataLog.items = []
  modalOpen.value = true
  loadLog(id)
  console.log(modalOpen.value)
}

function closeModal(i) {
  dataLog.items = []
  modalOpen.value = false
}

async function loadLog(id) {
  const url = `${store.server.url_backend}/operation/t_rencana_perdin/app_log?id=${id}`
  const res = await fetch(url, {
    headers: {
      'Content-Type': 'Application/json',
      Authorization: `${store.user.token_type} ${store.user.token}`
    },
  })
  if (!res.ok) throw new Error("Failed when trying to read data")
  const result = await res.json()
  dataLog.items = result
}

const optGroup = []
onBeforeMount(async () => {
  try {
    const dataURL = `${store.server.url_backend}/operation/t_rencana_perdin`
    const params = {
      simplest: true,
    }
    const fixedParams = new URLSearchParams(params)
    const res = await fetch(dataURL + '?' + fixedParams, {
      headers: {
        'Content-Type': 'Application/json',
        Authorization: `${store.user.token_type} ${store.user.token}`
      }
    })
    const resultJson = await res.json();
    console.log(resultJson)
    if (resultJson.data.length > 0) {
      resultJson.data?.forEach((item) => {
        if (!optGroup.includes(item.status)) {
          optGroup.push(item.status)
        }
      })
    }
  } catch (err) {
    isBadForm.value = true
    swal.fire({
      icon: 'warning',
      text: err,
      allowOutsideClick: false,
    })
  }
  isRequesting.value = false
})


const landing = reactive({
  actions: [
    {
      icon: 'trash',
      show: (row) => row['status'] == 'DRAFT',
      class: 'bg-red-600 text-light-100',
      title: "Hapus",
      // show: () => store.user.data.direktorat==='ADMIN INSTANSI',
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
      // show: () => store.user.data.direktorat==='ADMIN INSTANSI',
      click(row) {
        router.push(`${route.path}/${row.id}?` + tsId)
      }
    },
    {
      icon: 'edit',
      title: "Edit",
      show: (row) => !['POST', 'APPROVAL', 'APPROVED', 'REJECTED'].includes(row['status']),
      class: 'bg-blue-600 text-light-100',
      // show: () => store.user.data.direktorat==='ADMIN INSTANSI',
      click(row) {
        router.push(`${route.path}/${row.id}?action=Edit&` + tsId)
      }
    },
    {
      icon: 'location-arrow',
      title: "Post Data",
      class: 'bg-rose-700 rounded-lg text-white',
      show: (row) => !['POST', 'APPROVAL', 'APPROVED', 'REJECTED'].includes(row['status']),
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
              const dataURL = `${store.server.url_backend}/operation${endpointApi}/post`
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
      icon: 'location-arrow',
      title: "Send For Approval",
      class: 'bg-blue-700 rounded-lg text-white',
      show: (row) => row['status'] == 'POST',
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
              const dataURL = `${store.server.url_backend}/operation${endpointApi}/send_approval`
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
      // show: () => store.user.data.direktorat==='ADMIN INSTANSI',
      click(row) {
        router.push(`${route.path}/${row.id}?action=Copy&` + tsId)
      }
    },
    {
      icon: 'table',
      title: "Log Approval",
      class: 'bg-gray-700 rounded-lg text-white',
      show: (row) => !['POST', 'DRAFT'].includes(row['status']),
      click(row) {
        openModal(row.id)
      }
    }
  ],
  api: {
    url: `${store.server.url_backend}/operation${endpointApi}`,
    headers: {
      'Content-Type': 'Application/json',
      authorization: `${store.user.token_type} ${store.user.token}`
    },
    params: {
      scopes: 'respo',
      ...(() => {
        try {
          const raw = localStorage.getItem('respo')
          if (!raw) return {}
          const r = JSON.parse(raw)
          return {
            ...(r.m_subcomp_id ? { m_subcomp_id: r.m_subcomp_id } : {}),
            ...(r.m_branch_id ? { m_branch_id: r.m_branch_id } : {})
          }
        } catch (e) {
          return {}
        }
      })(),
      simplest: true,
      searchfield: 'this.id, this.total_biaya, m_kary.nama_lengkap, t_perdin.tugas',
    },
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
    headerName: 'Nama Karyawan',
    field: 'm_kary.nama_lengkap',
    filter: true,
    sortable: true,
    filter: 'ColFilter',
    resizable: true,
    flex: 1,
    cellClass: ['border-r', '!border-gray-200']
  },
  {
    headerName: 'Perdin',
    field: 't_perdin.tugas',
    filter: true,
    sortable: true,
    filter: 'ColFilter',
    resizable: true,
    flex: 1,
    cellClass: ['border-r', '!border-gray-200']
  },
  {
    headerName: 'Total Biaya',
    field: 'total_biaya',
    filter: true,
    sortable: true,
    filter: 'ColFilter',
    resizable: true,
    flex: 1,
    cellClass: ['border-r', '!border-gray-200']
  },
  {
    headerName: 'Catatan',
    field: 'desc',
    filter: true,
    sortable: true,
    filter: 'ColFilter',
    resizable: true,
    flex: 1,
    cellClass: ['border-r', '!border-gray-200']
  },
  {
    field: 'status',
    headerName: 'Status',
    filter: true,
    sortable: true,
    filter: 'ColFilter',
    filterParams: {
      options: optGroup
    },
    resizable: true, wrapText: true,
    flex: 1,
    cellClass: ['border-r', '!border-gray-200', 'justify-center'],
    cellRenderer: (params) => {
      return params.data['status']?.toUpperCase() == 'DRAFT'
        ? `<span class="text-gray-600 rounded-md text-xs font-medium px-4 py-1 inline-block capitalize">${params.data['status']?.toUpperCase()}</span>`
        : (params.data['status']?.toUpperCase() == 'POST' ? `<span class="text-amber-600 rounded-md text-xs font-medium px-4 py-1 inline-block capitalize">${params.data['status']?.toUpperCase()}</span>`
          : (params.data['status']?.toUpperCase() == 'APPROVAL' ? `<span class="text-blue-600 rounded-md text-xs font-medium px-4 py-1 inline-block capitalize">${params.data['status']?.toUpperCase()}</span>`
            : (params.data['status']?.toUpperCase() == 'APPROVED' ? `<span class="text-green-600 rounded-md text-xs font-medium px-4 py-1 inline-block capitalize">${params.data['status']?.toUpperCase()}</span>`
              : (params.data['status']?.toUpperCase() == 'REJECTED' ? `<span class="text-purple-600 rounded-md text-xs font-medium px-4 py-1 inline-block capitalize">${params.data['status']?.toUpperCase()}</span>`
                : (params.data['status']?.toUpperCase() == 'REVISED' ? `<span class="text-red-600 rounded-md text-xs font-medium px-4 py-1 inline-block capitalize">${params.data['status']?.toUpperCase()}</span>`
                  : `<span class="text-red-600 rounded-md text-xs font-medium px-4 py-1 inline-block capitalize">Status Tidak Terdaftar</span>`))))
        )
    }
  }
  ]
})

function filterShowData(params) {
  if (activeBtn.value === params) {
    activeBtn.value = null
  } else {
    activeBtn.value = params
  }
  if (params) {
    landing.api.params.where = `this.status='${params}'`
  }
  if (activeBtn.value == null) {
    // clear params filter
    landing.api.params.where = null
  }

  apiTable.value.reload()
}

function filterShowDataTab(params) {

  return detailArr.value.filter(item => {
    let match = true;
    if (params.periode && item.periode !== params.periode) {
      match = false;
    }
    return match;
  });
}


onActivated(() => {
  //  reload table api landing
  if (apiTable.value) {
    if (route.query.reload) {
      apiTable.value.reload()
    }
  }
})

//  @endif -------------------------------------------------END
watchEffect(() => store.commit('set', ['isRequesting', isRequesting.value]))