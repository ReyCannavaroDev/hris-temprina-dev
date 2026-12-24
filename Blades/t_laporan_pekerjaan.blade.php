@if(!$req->has('id'))
<div class="bg-white p-6 rounded-xl h-[570px] border-t-10 border-gray-500">
  <!-- <div class="flex items-center gap-x-4">
    <p>Filter Status :</p>
    <div class="gap-x-2 flex">
      <button @click="filterShowData('DRAFT',1)" :class="activeBtn === 1?'bg-gray-600 text-white hover:bg-gray-400':'border border-gray-600 text-gray-600 bg-white  hover:bg-gray-600 hover:text-white'" class="duration-300 transform hover:-translate-y-0.5 rounded-md py-1 px-2">DRAFT</button>
      <div class="flex my-auto h-4 w-0.5 bg-[#6E91D1]"></div>
      <button @click="filterShowData('POSTED',2)" :class="activeBtn === 2?'bg-green-600 text-white hover:bg-green-400':'border border-green-600 text-green-600 bg-white  hover:bg-green-600 hover:text-white'" class="duration-300 transform hover:-translate-y-0.5 rounded-md py-1 px-2">POSTED</button>
      <div class="flex my-auto h-4 w-0.5 bg-[#6E91D1]"></div>
      <button @click="filterShowData('IN APPROVAL',3)" :class="activeBtn === 3?'bg-blue-600 text-white hover:bg-blue-400':'border border-blue-600 text-blue-600 bg-white  hover:bg-blue-600 hover:text-white'" class="duration-300 transform hover:-translate-y-0.5 rounded-md py-1 px-2">IN APPROVAL</button>
      <div class="flex my-auto h-4 w-0.5 bg-[#6E91D1]"></div>
      <button @click="filterShowData('REVISED',4)" :class="activeBtn === 4?'bg-amber-600 text-white hover:bg-amber-400':'border border-amber-600 text-amber-600 bg-white  hover:bg-amber-600 hover:text-white'" class="duration-300 transform hover:-translate-y-0.5 rounded-md py-1 px-2">REVISED</button>
      <div class="flex my-auto h-4 w-0.5 bg-[#6E91D1]"></div>
      <button @click="filterShowData('HALF APPROVED',5)" :class="activeBtn === 5?'bg-gray-600 text-white hover:bg-gray-400':'border border-gray-600 text-gray-600 bg-white  hover:bg-gray-600 hover:text-white'" class="duration-300 transform hover:-translate-y-0.5 rounded-md py-1 px-2">HALF APPROVED</button>
      <div class="flex my-auto h-4 w-0.5 bg-[#6E91D1]"></div>
      <button @click="filterShowData('APPROVED',6)" :class="activeBtn === 6?'bg-green-600 text-white hover:bg-green-400':'border border-green-600 text-green-600 bg-white  hover:bg-green-600 hover:text-white'" class="duration-300 transform hover:-translate-y-0.5 rounded-md py-1 px-2">APPROVED</button>
      <div class="flex my-auto h-4 w-0.5 bg-[#6E91D1]"></div>
      <button @click="filterShowData('REJECTED',7)" :class="activeBtn === 7?'bg-red-600 text-white hover:bg-red-400':'border border-red-600 text-red-600 bg-white  hover:bg-red-600 hover:text-white'" class="duration-300 transform hover:-translate-y-0.5 rounded-md py-1 px-2">REJECTED</button>
    </div>
  </div> -->
  <TableApi ref='apiTable' :api="landing.api" :columns="landing.columns" :actions="landing.actions">
    <template #header>
      <div>
        <RouterLink :to="$route.path+'/create?'+(Date.parse(new Date()))" v-if="data.can_create"
          class="border border-blue-600 text-blue-600 bg-white  hover:bg-blue-600 hover:text-white duration-300 transform hover:-translate-y-0.5 rounded-md py-1 px-2">
          Create New
        </RouterLink>
      </div>
    </template>
  </TableApi>
  @verbatim
  <div v-show="modalOpen" class="fixed inset-0 flex items-center justify-center z-50">
    <div class="modal-overlay fixed inset-0 bg-black opacity-50"></div>
    <div class="modal-container bg-white w-[70%] mx-auto rounded shadow-lg z-50 overflow-y-auto">
      <div class="modal-content py-4 text-left px-6">
        <div class="modal-header flex items-center justify-between flex-wrap">
          <div class="flex items-center">
            <h3 class="text-xl font-semibold ml-2">Log Approval
              <span v-if="!dataLog?.items?.length" class="!text-red-600"> | Belum ada log approval</span>
            </h3>
          </div>
        </div>
        <div v-if="dataLog?.items?.length" class="modal-body">
          <table class="w-[100%] my-3 border">
            <thead>
              <tr class="border">
                <td class="border px-2 py-1 font-medium">Urutan</td>
                <td class="border px-2 py-1 font-medium">Nomor Transaksi</td>
                <td class="border px-2 py-1 font-medium">Tipe Aksi</td>
                <td class="border px-2 py-1 font-medium">Target</td>
                <td class="border px-2 py-1 font-medium">Tanggal Aksi</td>
                <td class="border px-2 py-1 font-medium">User Aksi</td>
                <td class="border px-2 py-1 font-medium">Catatan</td>
              </tr>
            </thead>
            <tr class="border" v-for="(d, i) in dataLog?.items" :key="i">
              <td class="border px-2 py-1">{{ i + 1 }}</td>
              <td class="border px-2 py-1">{{ d.trx_nomor ?? '-' }}</td>
              <td class="border px-2 py-1">{{ d.action_type ?? '-' }}</td>
              <td class="border px-2 py-1">
                {{ Array.isArray(d.target_approval) ? (d.target_approval[0] ?? '-') : (d.target_approval ?? '-') }}
              </td>
              <td class="border px-2 py-1">{{ d.action_at ?? '-' }}</td>
              <td class="border px-2 py-1">{{ d.action_user ?? '-' }}</td>
              <td class="border px-2 py-1">{{ d.action_note ?? '-' }}</td>
            </tr>
          </table>
        </div>
        <div class="modal-footer flex justify-end mt-2">
          <button type="button" @click="closeModal" class="modal-button bg-yellow-500 hover:bg-yellow-600 text-white font-semibold ml-2 px-2 py-1 rounded-sm">
            Tutup
          </button>
        </div>
      </div>
    </div>
  </div>
  @endverbatim
</div>
@else

@verbatim

<div class="flex flex-col gap-y-3">
  <div class="flex gap-x-4 px-2">
    <div class="flex flex-col border rounded-2xl shadow-sm px-6 py-6 <md:w-full w-full bg-white">

      <!-- HEADER START -->
      <div class=" text-white rounded-t-md pt-2 mb-6">
        <div class="flex items-center">
          <div>
            <h1 class="text-20px text-black font-bold">Form Laporan Pekerjaan </h1>
          </div>
        </div>
      </div>
      <!-- HEADER END -->

      <!-- FORM START -->
      <div class="grid <md:grid-cols-1 grid-cols-2 gap-x-20">
        <!-- START COLUMN -->

        <div>
          <label class="font-semibold">Pengajuan Pekerjaan<span class="text-red-500 space-x-0 pl-0">*</span></label>
          <FieldPopup :bind="{
    //readonly: store.user.data.user_type?.toLowerCase() === 'user' ? true : !actionText,
    clearable: false
  }" class="w-full py-2 !mt-0" :value="values.t_pengajuan_pekerjaan_id" @input="(v)=>{
              values.t_pengajuan_pekerjaan_id=v
              values.m_divisi_id = null
              values.m_branch_id = null
             }" @update:valueFull="(v)=>{
              values.m_divisi_id = v.['m_divisi_id']
              values.m_branch_id = v.['m_branch_id']
              values.start_date = v.['start_date']
              values.deadline_date = v.['deadline_date']
              values.pic_id = v.['pic_id']
              values.m_divisi_pic_id = v.['m_divisi_pic_id']
              values.request_id = v.['request_id']
              values.pekerjaan_sebelumnya_id = v.['pekerjaan_sebelumnya_id']
              values.pekerjaan = v.['pekerjaan']
              values.jenis_pekerjaan_id = v.['jenis_pekerjaan_id']
              values.created_at = v.['created_at']
              values.kode = v.['kode']
              $log(v)
              }" :errorText="formErrors.t_pengajuan_pekerjaan_id?'failed':''"
            :hints="formErrors.t_pengajuan_pekerjaan_id" valueField="id" displayField="kode" :api="{
                  url: `${store.server.url_backend}/operation/t_pengajuan_pekerjaan`,
                  headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}`},
                  params: {
                    join:false,
                  }
                }" placeholder="Pilih Pekerjaan" label="" :check="false" :columns="[
              {
                headerName: 'No',
                valueGetter: (p) => p.node.rowIndex + 1,
                width: 60,
                sortable: false, 
                resizable: false, 
                filter: false,
                cellClass: ['justify-center', 'bg-gray-50']
              },
              {
                flex: 1,
                field: 'pekerjaan',
                headerName: 'pekerjaan',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },
              {
                flex: 1,
                field: 'start_date',
                headerName: 'Tanggal Mulai',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },
              {
                flex: 1,
                field: 'deadline_date',
                headerName: 'Tanggal Selesai',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },              
            ]" />
        </div>

        <div>
          <label class="font-semibold">Nomor<span class="text-red-500 space-x-0 pl-0"></span></label>
          <FieldX :bind="{ readonly: true }" label="" class="w-full py-2 !mt-0" :value="values.kode"
            :errorText="formErrors.kode?'failed':''" @input="v=>values.kode=v" :hints="formErrors.kode" :check="false"
            label="" placeholder="Nomor" />
        </div>

        <div>
          <label class="col-span-12">Tanggal<label class="text-red-500 space-x-0 pl-0">*</label></label>
          <FieldX :bind="{ readonly: true, disabled:true }" type='date' class="w-full py-2 !mt-0"
            :value="values.created_at" :errorText="formErrors.created_at?'failed':''" @input="v=>values.created_at=v"
            :hints="formErrors.created_at" :check="false" label="" placeholder="Pilih Tanggal" />
        </div>

        <!-- <div v-if="store.user.data.user_type.toLowerCase() === 'admin'">
          <label class="font-semibold">User<span class="text-red-500 space-x-0 pl-0">*</span></label>
          <FieldPopup :bind="{ readonly: !actionText, clearable:false }" class="w-full py-2 !mt-0"
            :value="values.request_id" @input="(v)=>{
              values.request_id=v
              values.m_divisi_id = null
             }" @update:valueFull="(v)=>{
              values.m_divisi_id = v.['m_divisi.id']
              $log(v)
              }" :errorText="formErrors.request_id?'failed':''" :hints="formErrors.request_id" valueField="id"
            displayField="nama_lengkap" :api="{
                  url: `${store.server.url_backend}/operation/m_kary`,
                  headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}`},
                  params: {
                    simplest: true,
                    join: true,
                    scopes: 'divisi',
                    searchfield: 'this.id, this.nama_depan, this.nama_belakang, this.nama_lengkap, this.nik, m_branch.name, m_general.value, m_divisi.name_old',
                  }
                }" placeholder="Pilih Karyawan" label="" :check="false" :columns="[
              {
                headerName: 'No',
                valueGetter: (p) => p.node.rowIndex + 1,
                width: 60,
                sortable: false, 
                resizable: false, 
                filter: false,
                cellClass: ['justify-center', 'bg-gray-50']
              },
              {
                flex: 1,
                field: 'nik',
                headerName: 'NIK',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },
              {
                flex: 1,
                field: 'nama_lengkap',
                headerName: 'Nama',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },
              {
                flex: 1,
                field: 'm_zona.nama',
                headerName: 'Zona',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },              
              {
                flex: 1,
                field: 'm_dir.nama',
                headerName: 'Direktorat',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },
              {
                flex: 1,
                field: 'm_general.value',
                headerName: 'Divisi',
                valueGetter: (p) => (p.data?.nama_divisi && p.data.nama_divisi !== '-') ? p.data.nama_divisi : ((p.data?.['m_divisi.name_old'] && p.data['m_divisi.name_old'] !== '-') ? p.data['m_divisi.name_old'] : (p.data?.['m_divisi.name'] && isNaN(p.data['m_divisi.name']) ? p.data['m_divisi.name'] : '-')),
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },      
              {
                flex: 1,
                field: 'm_dept.nama',
                headerName: 'Departemen',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },                                         
            ]" />
        </div> -->

        <div>
          <label class="font-semibold">User<span class="text-red-500 space-x-0 pl-0">*</span></label>
          <FieldPopup :bind="{
    //readonly: store.user.data.user_type?.toLowerCase() === 'user' ? true : !actionText,
    clearable: false
  }" class="w-full py-2 !mt-0" :value="values.request_id" @input="(v)=>{
              values.request_id=v
              values.m_divisi_id = null
              values.m_branch_id = null
             }" @update:valueFull="(v)=>{
              values.m_divisi_id = v?.['m_divisi_id'] || v?.['m_divisi.id'] || null
              values.m_branch_id = v?.['m_branch_id'] || v?.['m_branch.id'] || null
              $log(v)
              }" :errorText="formErrors.request_id?'failed':''" :hints="formErrors.request_id" valueField="id"
            displayField="nama_lengkap" :api="{
                  url: `${store.server.url_backend}/operation/m_kary`,
                  headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}`},
                  params: {
                    simplest: true,
                    join: true,
                    scopes: 'divisi',
                    searchfield: 'this.id, this.nama_depan, this.nama_belakang, this.nama_lengkap, this.nik, m_branch.name, m_general.value, m_divisi.name_old',
                  }
                }" placeholder="Pilih Karyawan" label="" :check="false" :columns="[
              {
                headerName: 'No',
                valueGetter: (p) => p.node.rowIndex + 1,
                width: 60,
                sortable: false, 
                resizable: false, 
                filter: false,
                cellClass: ['justify-center', 'bg-gray-50']
              },
              {
                flex: 1,
                field: 'nik',
                headerName: 'NIK',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },
              {
                flex: 1,
                field: 'nama_lengkap',
                headerName: 'Nama',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },
              {
                flex: 1,
                field: 'm_branch.name',
                headerName: 'Cabang',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },
              {
                flex: 1,
                field: 'm_zona.nama',
                headerName: 'Zona',
                hide: true,
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },              
              {
                flex: 1,
                field: 'm_dir.nama',
                headerName: 'Direktorat',
                hide: true,
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },
              {
                flex: 1,
                field: 'm_general.value',
                headerName: 'Divisi',
                valueGetter: (p) => (p.data?.nama_divisi && p.data.nama_divisi !== '-') ? p.data.nama_divisi : ((p.data?.['m_divisi.name_old'] && p.data['m_divisi.name_old'] !== '-') ? p.data['m_divisi.name_old'] : (p.data?.['m_divisi.name'] && isNaN(p.data['m_divisi.name']) ? p.data['m_divisi.name'] : '-')),
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },      
              {
                flex: 1,
                field: 'm_dept.nama',
                headerName: 'Departemen',
                hide: true,
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },                                         
            ]" />
        </div>

        <div>
          <label class="col-span-12">Divisi User<label class="text-red-500 space-x-0 pl-0">*</label></label>
          <FieldSelect class="w-full py-2 !mt-0" :bind="{ disabled: true, readonly: true, clearable:false }"
            :value="values.m_divisi_id" @input="v=>values.m_divisi_id=v" :errorText="formErrors.m_divisi_id?'failed':''"
            :hints="formErrors.m_divisi_id" valueField="id" displayField="name.value" :api="{
                url: `${store.server.url_backend}/operation/m_divisi`,
                headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}`},
                params: {
                  scopes: 'Name'
                }
            }" placeholder="Auto Field By Karyawan" label="" fa-icon="" :check="false" />
        </div>

        <div>
          <label class="col-span-12">Cabang User<label class="text-red-500 space-x-0 pl-0">*</label></label>
          <FieldSelect class="w-full py-2 !mt-0" :bind="{ disabled: true, readonly: true, clearable:false }"
            :value="values.m_branch_id" @input="v=>values.m_branch_id=v" :errorText="formErrors.m_branch_id?'failed':''"
            :hints="formErrors.m_branch_id" valueField="id" displayField="name" :api="{
                url: `${store.server.url_backend}/operation/m_branch`,
                headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}`},
                params: {
                }
            }" placeholder="Auto Field By Karyawan" label="" fa-icon="" :check="false" />
        </div>

        <div>
          <label class="font-semibold">PIC<span class="text-red-500 space-x-0 pl-0">*</span></label>
          <FieldPopup :bind="{
    //readonly: store.user.data.user_type?.toLowerCase() === 'user' ? true : !actionText,
    clearable: false
  }" class="w-full py-2 !mt-0" :value="values.pic_id" @input="(v)=>{
              values.pic_id=v
              values.m_divisi_pic_id = null
             }" @update:valueFull="(v)=>{
              values.m_divisi_pic_id = v.['m_divisi.id']
              $log(v)
              }" :errorText="formErrors.pic_id?'failed':''" :hints="formErrors.pic_id" valueField="id"
            displayField="nama_lengkap" :api="{
                  url: `${store.server.url_backend}/operation/m_kary`,
                  headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}`},
                  params: {
                    simplest: true,
                    join: true,
                    scopes: 'divisi',
                    searchfield: 'this.id, this.nama_depan, this.nama_belakang, this.nama_lengkap, this.nik, m_branch.name, m_general.value, m_divisi.name_old',
                  }
                }" placeholder="Pilih Karyawan" label="" :check="false" :columns="[
              {
                headerName: 'No',
                valueGetter: (p) => p.node.rowIndex + 1,
                width: 60,
                sortable: false, 
                resizable: false, 
                filter: false,
                cellClass: ['justify-center', 'bg-gray-50']
              },
              {
                flex: 1,
                field: 'nik',
                headerName: 'NIK',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },
              {
                flex: 1,
                field: 'nama_lengkap',
                headerName: 'Nama',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },
              {
                flex: 1,
                field: 'm_zona.nama',
                headerName: 'Zona',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },              
              {
                flex: 1,
                field: 'm_dir.nama',
                headerName: 'Direktorat',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },
              {
                flex: 1,
                field: 'm_general.value',
                headerName: 'Divisi',
                valueGetter: (p) => (p.data?.nama_divisi && p.data.nama_divisi !== '-') ? p.data.nama_divisi : ((p.data?.['m_divisi.name_old'] && p.data['m_divisi.name_old'] !== '-') ? p.data['m_divisi.name_old'] : (p.data?.['m_divisi.name'] && isNaN(p.data['m_divisi.name']) ? p.data['m_divisi.name'] : '-')),
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },      
              {
                flex: 1,
                field: 'm_dept.nama',
                headerName: 'Departemen',
                sortable: false, 
                resizable: true, 
                filter: 'ColFilter',
                cellClass: ['border-r', '!border-gray-200', 'justify-center']
              },                                         
            ]" />
        </div>

        <div>
          <label class="col-span-12">PIC Divisi</label>
          <FieldSelect class="w-full py-2 !mt-0" :bind="{ disabled: true, readonly: true, clearable:false }"
            :value="values.m_divisi_pic_id" @input="v=>values.m_divisi_pic_id=v"
            :errorText="formErrors.m_divisi_pic_id?'failed':''" :hints="formErrors.m_divisi_pic_id" valueField="id"
            displayField="name.value" :api="{
                url: `${store.server.url_backend}/operation/m_divisi`,
                headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}`},
                params: {
                  scopes: 'Name'
                }
            }" placeholder="Auto Field By Karyawan" label="" fa-icon="" :check="false" />
        </div>

        <div>
          <label class="col-span-12">Pekerjaan Sebelumnya</label>
          <FieldSelect class="w-full py-2 !mt-0" :bind="{ disabled: !actionText, clearable:false }"
            :value="values.t_work_log_id" @input="v=>values.t_work_log_id=v"
            :errorText="formErrors.t_work_log_id?'failed':''" :hints="formErrors.t_work_log_id" valueField="id"
            displayField="pekerjaan" :api="{
                url: `${store.server.url_backend}/operation/t_work_log`,
                headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}`},
                params: {
                  //where: `this.group = 'JENIS_PEKERJAAN'`,
                  simplest:true,
                  transform:false,
                  join:false
                }
            }" placeholder="Pilih Pekerjaan Sebelumnya" label="" fa-icon="" :check="false" />
        </div>

        <div>
          <label class="col-span-12">Jenis Pekerjaan<label class="text-red-500 space-x-0 pl-0">*</label></label>
          <FieldSelect class="w-full py-2 !mt-0" :bind="{ disabled: !actionText, clearable:false }"
            :value="values.jenis_pekerjaan_id" @input="v=>values.jenis_pekerjaan_id=v"
            :errorText="formErrors.jenis_pekerjaan_id?'failed':''" :hints="formErrors.jenis_pekerjaan_id"
            valueField="id" displayField="value" :api="{
                url: `${store.server.url_backend}/operation/m_general`,
                headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}`},
                params: {
                  where: `this.group = 'JENIS_PEKERJAAN'`,
                  simplest:true,
                  transform:false,
                  join:false
                }
            }" placeholder="Pilih Jenis Pekerjaan" label="" fa-icon="" :check="false" />
        </div>

        <div>
          <label class="col-span-12">Pekerjaan<label class="text-red-500 space-x-0 pl-0">*</label></label>
          <FieldX class="w-full py-2 !mt-0" :bind="{ readonly: !actionText }" :value="values.pekerjaan"
            :errorText="formErrors.pekerjaan?'failed':''" @input="v=>values.pekerjaan=v" :hints="formErrors.pekerjaan"
            placeholder="Masukkan Pekerjaan" label="" fa-icon="" :check="false" />
        </div>

        <div>
          <label class="col-span-12">Start<label class="text-red-500 space-x-0 pl-0">*</label></label>
          <FieldX type="date" typeProps="date" class="w-full py-2 !mt-0" :bind="{ readonly: !actionText }"
            :value="values.start_date" :errorText="formErrors.start_date?'failed':''" @input="v=>values.start_date=v"
            :hints="formErrors.start_date" placeholder="Masukkan Start " label="" fa-icon="" :check="false" />
        </div>

        <div>
          <label class="col-span-12">Deadline<label class="text-red-500 space-x-0 pl-0">*</label></label>
          <FieldX type="date" typeProps="date" class="w-full py-2 !mt-0" :bind="{ readonly: !actionText }"
            :value="values.deadline_date" :errorText="formErrors.deadline_date?'failed':''"
            @input="v=>values.deadline_date=v" :hints="formErrors.deadline_date" placeholder="Masukkan Deadline"
            label="" fa-icon="" :check="false" />
        </div>

        <div>
          <label class="col-span-12">Finish</label>
          <FieldX type="date" class="w-full py-2 !mt-0" :bind="{ readonly:!actionText, disabled:!actionText }"
            :value="values.finish_date" :errorText="formErrors.finish_date?'failed':''" @input="v=>values.finish_date=v"
            :hints="formErrors.finish_date" placeholder="Masukkan Tanggal Selesai" label="" fa-icon="" :check="false" />
        </div>
        <div>
          <label class="col-span-12">Sebelum</label>
          <FieldX class="w-full py-2 !mt-0" :bind="{ readonly: !actionText }" :value="values.sebelum"
            :errorText="formErrors.sebelum?'failed':''" @input="v=>values.sebelum=v" :hints="formErrors.sebelum"
            placeholder="Masukkan Text" label="" fa-icon="" :check="false" />
        </div>
        <div>
          <label class="col-span-12">Tindakan</label>
          <FieldX class="w-full py-2 !mt-0" :bind="{ readonly: !actionText }" :value="values.tindakan"
            :errorText="formErrors.tindakan?'failed':''" @input="v=>values.tindakan=v" :hints="formErrors.tindakan"
            placeholder="Masukkan Text" label="" fa-icon="" :check="false" />
        </div>

        <div>
          <label class="col-span-12">Setelah</label>
          <FieldX class="w-full py-2 !mt-0" :bind="{ readonly: !actionText }" :value="values.setelah"
            :errorText="formErrors.setelah?'failed':''" @input="v=>values.setelah=v" :hints="formErrors.setelah"
            placeholder="Masukkan Text" label="" fa-icon="" :check="false" />
        </div>

        <div>
          <label class="col-span-12">Catatan</label>
          <FieldX type="textarea" class="w-full py-2 !mt-0" :bind="{ readonly: !actionText }" :value="values.keterangan"
            :errorText="formErrors.keterangan?'failed':''" @input="v=>values.keterangan=v"
            :hints="formErrors.keterangan" placeholder="Masukkan Catatan" label="" fa-icon="" :check="false" />
        </div>

        <!-- BLOK PENILAIAN & SCORE (Hanya tampil untuk User/Penilai/Admin dan disembunyikan dari PIC) -->
        <template v-if="canViewPenilaian">
          <div class="col-span-2 mt-4 pt-4 border-t border-gray-200">
            <h3 class="font-bold text-gray-800 text-sm mb-1 flex items-center gap-1.5">
              <span class="text-amber-500 text-base">★</span> Penilaian Kinerja Pekerjaan
              <span v-if="route.query.is_approval" class="text-xs font-normal text-gray-500">(Diisi oleh User / Penilai saat Approval)</span>
              <span v-else class="text-xs font-normal text-gray-500">(Confidential - Hanya untuk Penilai / Admin)</span>
            </h3>
          </div>

          <!-- Komponen Score / Rating 1-5 Bintang -->
          <div>
            <label class="font-semibold block mb-1">
              Rating Penilaian (Score)
              <span v-if="route.query.is_approval" class="text-red-500">*</span>
            </label>

            <!-- Mode Approval: Interaktif Bintang bisa diklik (1 - 5) -->
            <div v-if="route.query.is_approval" class="py-2">
              <div class="flex items-center gap-3">
                <div class="flex items-center gap-1 bg-gray-50 p-1.5 rounded-md border border-gray-200">
                  <button
                    v-for="star in [1, 2, 3, 4, 5]"
                    :key="star"
                    type="button"
                    @click="values.score = String(star)"
                    class="text-2xl transition-transform hover:scale-125 focus:outline-none cursor-pointer leading-none px-1"
                    :class="parseInt(values.score || 0) >= star ? 'text-amber-400' : 'text-gray-300 hover:text-amber-200'"
                    :title="ratingLabels[star]"
                  >
                    ★
                  </button>
                </div>
                <span v-if="values.score" class="text-xs font-semibold px-2.5 py-1 rounded bg-amber-50 text-amber-700 border border-amber-200">
                  {{ ratingLabels[parseInt(values.score)] || (values.score + ' / 5') }}
                </span>
                <span v-else class="text-xs text-gray-400 italic">
                  Klik bintang untuk memberi nilai (1 - 5)
                </span>
              </div>
              <p v-if="formErrors.score" class="text-xs text-red-500 mt-1">Rating wajib dipilih</p>
            </div>

            <!-- Mode View / Readonly: Bintang Readonly -->
            <div v-else class="py-2">
              <div class="flex items-center gap-2">
                <div class="flex items-center gap-0.5 text-xl">
                  <span
                    v-for="star in [1, 2, 3, 4, 5]"
                    :key="star"
                    :class="parseInt(values.score || 0) >= star ? 'text-amber-400' : 'text-gray-300'"
                  >
                    ★
                  </span>
                </div>
                <span class="text-xs font-semibold px-2.5 py-0.5 rounded bg-gray-100 text-gray-700">
                  {{ ratingLabels[parseInt(values.score)] || (values.score ? values.score + ' / 5' : 'Belum Dinilai') }}
                </span>
              </div>
            </div>
          </div>

          <!-- Catatan Penilaian -->
          <div>
            <label class="font-semibold block mb-1">
              Catatan Penilaian
              <span v-if="route.query.is_approval" class="text-red-500">*</span>
            </label>
            <!-- Saat approval, bind ke values.catatan (yang dikirim ke backend sebagai catatan penilaian) -->
            <FieldX
              v-if="route.query.is_approval"
              type="textarea"
              class="w-full py-1 !mt-0"
              :bind="{ readonly: false }"
              :value="values.catatan"
              :errorText="formErrors.catatan ? 'failed' : ''"
              @input="v => { values.catatan = v; values.catatan_penilaian = v; }"
              :hints="formErrors.catatan"
              :check="false"
              label=""
              placeholder="Tuliskan catatan evaluasi penilaian pekerjaan..."
            />
            <!-- Saat view biasa, tampilkan values.catatan_penilaian readonly -->
            <FieldX
              v-else
              type="textarea"
              class="w-full py-1 !mt-0"
              :bind="{ readonly: true }"
              :value="values.catatan_penilaian || values.catatan"
              :check="false"
              label=""
              placeholder="Tidak ada catatan penilaian"
            />
          </div>
        </template>

      </div>
      <hr class="mt-10">
      <!-- FORM END -->

      <div class="flex justify-end gap-4">
        <button
          v-show="route.params.id !== 'create' && (route.query.is_approval || !['DRAFT', 'POSTED'].includes((values.status || '').toUpperCase()))"
          type="button"
          @click="openModal(values?.id ?? route.params.id)"
          class="mt-2 bg-gray-700 hover:bg-gray-800 text-white px-[24px] py-[12px] rounded-[6px]"
        >
          <icon fa="table" size="sm" /> Log Approval
        </button>
        <button v-show="route.query.is_approval" class="mt-2 bg-green-500 text-white hover:bg-green-600 px-[36.5px] py-[12px] rounded-[6px]" @click="onProcess('approve')">
        Approve
      </button>
        <button v-show="route.query.is_approval" class="mt-2 bg-rose-500 text-white hover:bg-rose-600 px-[36.5px] py-[12px] rounded-[6px]" @click="onProcess('reject')">
        Reject
      </button>
        <button v-show="route.query.is_approval" class="mt-2 bg-amber-500 text-white hover:bg-amber-600 px-[36.5px] py-[12px] rounded-[6px]" @click="onProcess('revise')">
        Revise
      </button>
        <button  @click="onBack" class="mt-2 bg-[#EF4444] hover:bg-[#ed3232] text-white px-[36.5px] py-[12px] rounded-[6px] w-32">
            Batal
        </button>
        <button v-show="actionText" @click="onSave" class="mt-2 bg-[#10B981] hover:bg-[#0ea774] text-white px-[36.5px] py-[12px] rounded-[6px] w-32">
            Simpan
        </button>
      </div>
    </div>

  </div>

  <div v-show="modalOpen" class="fixed inset-0 flex items-center justify-center z-50">
    <div class="modal-overlay fixed inset-0 bg-black opacity-50"></div>
    <div class="modal-container bg-white w-[70%] mx-auto rounded shadow-lg z-50 overflow-y-auto">
      <div class="modal-content py-4 text-left px-6">
        <div class="modal-header flex items-center justify-between flex-wrap">
          <div class="flex items-center">
            <h3 class="text-xl font-semibold ml-2">Log Approval
              <span v-if="!dataLog?.items?.length" class="!text-red-600"> | Belum ada log approval</span>
            </h3>
          </div>
        </div>
        <div v-if="dataLog?.items?.length" class="modal-body">
          <table class="w-[100%] my-3 border">
            <thead>
              <tr class="border">
                <td class="border px-2 py-1 font-medium">Urutan</td>
                <td class="border px-2 py-1 font-medium">Nomor Transaksi</td>
                <td class="border px-2 py-1 font-medium">Tipe Aksi</td>
                <td class="border px-2 py-1 font-medium">Target</td>
                <td class="border px-2 py-1 font-medium">Tanggal Aksi</td>
                <td class="border px-2 py-1 font-medium">User Aksi</td>
                <td class="border px-2 py-1 font-medium">Catatan</td>
              </tr>
            </thead>
            <tr class="border" v-for="(d, i) in dataLog?.items" :key="i">
              <td class="border px-2 py-1">{{ i + 1 }}</td>
              <td class="border px-2 py-1">{{ d.trx_nomor ?? '-' }}</td>
              <td class="border px-2 py-1">{{ d.action_type ?? '-' }}</td>
              <td class="border px-2 py-1">
                {{ Array.isArray(d.target_approval) ? (d.target_approval[0] ?? '-') : (d.target_approval ?? '-') }}
              </td>
              <td class="border px-2 py-1">{{ d.action_at ?? '-' }}</td>
              <td class="border px-2 py-1">{{ d.action_user ?? '-' }}</td>
              <td class="border px-2 py-1">{{ d.action_note ?? '-' }}</td>
            </tr>
          </table>
        </div>
        <div class="modal-footer flex justify-end mt-2">
          <button type="button" @click="closeModal" class="modal-button bg-yellow-500 hover:bg-yellow-600 text-white font-semibold ml-2 px-2 py-1 rounded-sm">
            Tutup
          </button>
        </div>
      </div>
    </div>
  </div>

</div>

@endverbatim
@endif