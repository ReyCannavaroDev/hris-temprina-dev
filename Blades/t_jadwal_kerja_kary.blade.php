<!-- LANDING -->
@if(!$req->has('id'))
<div class="bg-white p-1 rounded-md border-t-10 border-gray-500">
  <div class="flex flex-wrap justify-between items-center gap-2 px-2.5 py-2">
    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
      <p class="text-sm font-medium text-gray-700">Filter Status :</p>
      <div class="flex items-center gap-x-2">
        <button type="button" @click="filterShowData(true,1)" :aria-pressed="activeBtn === 1 ? 'true' : 'false'" :class="activeBtn === 1?'bg-green-600 text-white hover:bg-green-500 border border-green-600':'border border-green-600 text-green-700 bg-white hover:bg-green-600 hover:text-white'" class="cursor-pointer duration-200 rounded-md py-1 px-2.5 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-green-600 focus:ring-offset-1">Active</button>
        <div class="flex my-auto h-4 w-0.5 bg-[#6E91D1]"></div>
        <button type="button" @click="filterShowData(false,2)" :aria-pressed="activeBtn === 2 ? 'true' : 'false'" :class="activeBtn === 2?'bg-red-600 text-white hover:bg-red-500 border border-red-600':'border border-red-600 text-red-700 bg-white hover:bg-red-600 hover:text-white'" class="cursor-pointer duration-200 rounded-md py-1 px-2.5 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-red-600 focus:ring-offset-1">Non Active</button>
      </div>
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <ButtonMultiSelect title="Karyawan Belum Ada Jadwal" :api="{
        url: `${store.server.url_backend}/operation/m_kary`,
        headers: {
          'Content-Type': 'Application/json',
          Authorization: `${store.user.token_type} ${store.user.token}`
        },
        params: {
          m_subcomp_id : data.subcomp_id || null,
          m_branch_id : data.branch_id || null,
          m_divisi_id : !isUserHC ? (data.divisi_id || 0) : null,
          where: !isUserHC && data.divisi_id ? `this.is_active='true' AND this.m_divisi_id = ${data.divisi_id}` : `this.is_active='true'`,
          simplest: true,
          join: true,
          transform: true,
          scopes: 'nonos,respo,tanpa_jadwal',
          searchfield: 'this.nama_lengkap,m_posisi.name,m_branch.name'
        }
      }" :bind="{ readonly: false, searchable: true }" valueField="id" placeholder="Pilih Karyawan Belum Ada Jadwal" :check="true" @add="multiCreate" :columns="[
        { headerName: 'No', valueGetter:(p)=>p.node.rowIndex + 1, width: 60, cellClass: ['justify-start', 'bg-gray-50'], searchable:true },
        { flex: 1, field: 'kode', headerName: 'Kode', cellClass: ['border-r', '!border-gray-200', 'justify-start'], searchable:true },
        { flex: 1, field: 'nama_lengkap', headerName: 'Nama', cellClass: ['border-r', '!border-gray-200', 'justify-start'], searchable:true },
        { flex: 1, field: 'm_branch.name', headerName: 'Cabang', cellClass: ['border-r', '!border-gray-200', 'justify-start'], searchable:true },
        { flex: 1, field: 'm_posisi.name', headerName: 'Posisi', cellClass: ['border-r', '!border-gray-200', 'justify-start'], searchable:true }
      ]">
        <div
          class="flex justify-center items-center px-2.5 py-1.5 text-xs font-medium rounded border border-amber-700 text-amber-800 bg-white hover:bg-amber-700 hover:text-white transition-colors duration-200 cursor-pointer">
          <icon fa="calendar" size="sm mr-1" /> Belum Ada Jadwal<span v-if="tanpaJadwalCount !== null" class="ml-1 font-semibold" v-text="'(' + tanpaJadwalCount + ')'"></span>
        </div>
      </ButtonMultiSelect>

      <ButtonMultiSelect title="Tambah Akses" ref="infoOutstanding" :api="{
        url: `${store.server.url_backend}/operation/m_kary`,
        headers: {
          'Content-Type': 'Application/json',
          Authorization: `${store.user.token_type} ${store.user.token}`
        },
        params: {
          m_subcomp_id : data.subcomp_id || null,
          m_branch_id : data.branch_id || null,
          m_divisi_id : !isUserHC ? (data.divisi_id || 0) : null,
          where: !isUserHC && data.divisi_id ? `this.is_active='true' AND this.m_divisi_id = ${data.divisi_id}` : `this.is_active='true'`,
          simplest: true,
          join: true,
          transform: true,
          scopes: 'nonos,respo',
          searchfield: 'this.nama_lengkap,m_posisi.name,m_branch.name'
        }
      }" :bind="{ readonly: false, searchable: true }" valueField="id" placeholder="Pilih Karyawan" :check="true" @add="multiCreate" :columns="[
        { headerName: 'No', valueGetter:(p)=>p.node.rowIndex + 1, width: 60, cellClass: ['justify-start', 'bg-gray-50'], searchable:true },
        { flex: 1, field: 'kode', headerName: 'Kode', cellClass: ['border-r', '!border-gray-200', 'justify-start'], searchable:true },
        { flex: 1, field: 'nama_lengkap', headerName: 'Nama', cellClass: ['border-r', '!border-gray-200', 'justify-start'], searchable:true },
        { flex: 1, field: 'm_branch.name', headerName: 'Cabang', cellClass: ['border-r', '!border-gray-200', 'justify-end'], searchable:true },
        { flex: 1, field: 'm_posisi.name', headerName: 'Posisi', cellClass: ['border-r', '!border-gray-200', 'justify-end'], searchable:true },
        { flex: 1, field: 'jadwal_kerja_label', headerName: 'Jadwal Saat Ini', cellClass: ['border-r', '!border-gray-200', 'justify-start'], searchable:false, valueFormatter: (p) => p.value || 'Belum Diisi' }
      ]">
        <div
          class="flex justify-center w-full h-full items-center px-2.5 py-1.5 text-xs font-medium rounded text-white bg-blue-600 hover:bg-blue-700 transition-colors duration-200 cursor-pointer">
          <icon fa="plus" size="sm mr-0.5" /> Create New
        </div>
      </ButtonMultiSelect>
    </div>
  </div>

  <hr>
  <TableApi ref='apiTable' :api="landing.api" :columns="landing.columns" :actions="landing.actions"
    class="h-full">
  </TableApi>

  <div class="flex items-center gap-x-2">
  </div>
</div>
@else

<!-- CONTENT -->
@verbatim
<div class="flex flex-col position: sticky border rounded-md shadow-md md:w-full w-full p-0 bg-white border-none">
  <div class="bg-gray-500 text-white rounded-t-md py-2 px-4">
    <div class="flex items-center">
      <Icon fa="arrow-left" class="cursor-pointer mr-2 font-bold hover:text-yellow-500" title="Kembali"
        @click="onBack" />
      <div>
        <h1 class="text-20px font-bold">Form Jadwal Kerja</h1>
        <p class="text-gray-100">Jadwal Kerja</p>
      </div>
    </div>
  </div>

  <div class="p-4 grid <md:grid-cols-1 grid-cols-2 gap-2 ">

    <div>
      <label class="col-span-12">JADWAL KERJA</label>
      <FieldPopup :bind="{ readonly: !actionText }" :value="values.t_jadwal_kerja_n_id"
        @input="(v)=>values.t_jadwal_kerja_n_id=v" :errorText="formErrors.t_jadwal_kerja_n_id?'failed':''"
        :hints="formErrors.t_jadwal_kerja_n_id" valueField="id" displayField="keterangan"
        @update:valueFull="(response) => onJadwalSelected(response)" :api="{
          url: `${store.server.url_backend}/operation/t_jadwal_kerja_n`,
          headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}`},
          params: {
              simplest: true,
              transform:true,
              join:false,
              where: `this.status='AKTIF'`
          }
        }" placeholder="" label="" fa-icon="" :check="false" :columns="[{
          headerName: 'No',
          valueGetter:(p)=>p.node.rowIndex + 1,
          width: 60,
          sortable: false, resizable: false, filter: false,
          cellClass: ['justify-center', 'bg-gray-50']
        },
        {
          flex: 1,
          headerName:'Keterangan',
          field: 'keterangan',
          sortable: false, resizable: true, filter: 'ColFilter',
          cellClass: ['border-r', '!border-gray-200', 'justify-center']
        }]" />
    </div>

    <div>
      <label class="font-semibold">Status</label>
      <FieldSelect :bind="{ disabled: !actionText, clearable: false }" :value="values.status"
        @input="v => values.status = v" :errorText="formErrors.status ? 'failed' : ''" :hints="formErrors.status"
        valueField="id" displayField="name"
        :options="[ { id: 'AKTIF', name: 'Active' }, { id: 'NON AKTIF', name: 'Non Active' } ]" placeholder="" label=""
        :check="false" />
    </div>

    <div>
      <label class="col-span-12">Tanggal Mulai</label>
      <FieldX type="date" :bind="{ readonly: !actionText, disabled : !actionText }" :value="values.start_date"
        :errorText="formErrors.start_date?'failed':''" @input="v=>values.start_date=v" :hints="formErrors.start_date"
        placeholder="" label="" fa-icon="" :check="false" />
    </div>

    <div>
      <label class="col-span-12">SUB</label>
      <FieldSelect :bind="{ disabled: !actionText, clearable:false}" :value="values.m_subcomp_id"
        @input="v=>values.m_subcomp_id=v" :errorText="formErrors.m_subcomp_id?'failed':''"
        :hints="formErrors.m_subcomp_id" valueField="id" displayField="name" :api="{
        url: `${store.server.url_backend}/operation/m_subcomp`,
        headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}`},
        params: {
          simplest:true,
          transform:false,
          join:false,
          where: `this.is_active='true'`
        }
    }" placeholder="" label="" fa-icon="" :check="false" />
    </div>

    <div>
      <label class="col-span-12">Branch</label>
      <FieldSelect :bind="{ disabled: !actionText || !isUserHC, clearable: false }" :value="values.m_branch_id"
        @input="v => {
          const prevBranch = values.m_branch_id;
          values.m_branch_id = v;
          if (isUserHC && prevBranch && v !== prevBranch) {
            values.m_divisi_id = null;
            values.m_kary_id = [];
          }
        }" :errorText="formErrors.m_branch_id ? 'failed' : ''" :hints="formErrors.m_branch_id"
        valueField="id" displayField="name" :api="{
                  url: `${store.server.url_backend}/operation/m_branch`,
                  headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}`},
                  params: {
                    simplest: true,
                    transform: false,
                    join: false,
                    where: `this.is_active='true'`
                  }
              }" placeholder="Pilih Cabang" label="" fa-icon="" :check="false" />
    </div>

    <div>
      <label class="col-span-12">Divisi</label>
      <FieldSelect :key="values.m_branch_id" :bind="{ disabled: !actionText || (!isUserHC && values.m_divisi_id), clearable: false }" :value="values.m_divisi_id"
        @input="v => {
          values.m_divisi_id = v;
          values.m_kary_id = [];
        }" :errorText="formErrors.m_divisi_id ? 'failed' : ''" :hints="formErrors.m_divisi_id"
        valueField="id" displayField="name.value" :api="{
                url: `${store.server.url_backend}/operation/m_divisi`,
                headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}`},
                params: {
                  scopes: 'Name',
                  transform: true,
                  join: false,
                  where: values.m_branch_id ? `this.is_active='true' AND this.m_branch_id = ${values.m_branch_id}` : `this.is_active='true'`
                }
              }" placeholder="Pilih Divisi" label="" fa-icon="" :check="false" />
    </div>

    <div>
      <label class="col-span-12">Karyawan</label>
      <FieldSelect :key="(values.m_branch_id || data.branch_id || '') + '_' + (values.m_divisi_id || '')" :bind="{ disabled: !actionText, clearable: false, multiple: true }" :value="values.m_kary_id"
        @input="v => values.m_kary_id = v" :errorText="formErrors.m_kary_id ? 'failed' : ''" :hints="formErrors.m_kary_id"
        valueField="id" displayField="nama_lengkap" :api="{
        url: `${store.server.url_backend}/operation/m_kary`,
        headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}`},
        params: {
          transform: true,
          scopes: 'respo,nonos',
          m_subcomp_id: values.m_subcomp_id || data.subcomp_id || null,
          m_branch_id: values.m_branch_id || data.branch_id || null,
          m_divisi_id: values.m_divisi_id || null,
          where: values.m_divisi_id ? `this.is_active='true' AND this.m_divisi_id = ${values.m_divisi_id}` : `this.is_active='true'`,
        }
        }" placeholder="Pilih Karyawan" label="" fa-icon="" :check="false" />
    </div>

    <div>
      <label class="col-span-12">Deskripsi</label>
      <FieldX type="textarea" :bind="{ readonly: !actionText }" :value="values.desc"
        :errorText="formErrors.desc?'failed':''" @input="v=>values.desc=v" :hints="formErrors.desc" placeholder="Deskripsi (Opsional)"
        label="" fa-icon="" :check="false" />
    </div>

    <div class="col-span-2 mt-5 mb-3">
      <div class="text-20px font-semibold">
        <h2>Detail Jadwal kerja</h2>
      </div>
      <p class="text-xs text-gray-500">Preview jam kerja dari Master Jadwal Kerja terpilih (read-only).</p>
    </div>

    <div class="col-span-2">
      <table class="w-[100%] overflow-x-auto table-auto border border-[#CACACA] pt-4">
        <thead>
          <tr class="border">
            <td class="text-[#8f8f8f] font-semibold text-[12px] text-capitalize p-2 text-center w-[5%] border bg-[#f8f8f8] border-[#CACACA]">No</td>
            <td class="text-[#8f8f8f] font-semibold text-[12px] text-capitalize p-2 text-center border bg-[#f8f8f8] border-[#CACACA]">Hari</td>
            <td class="text-[#8f8f8f] font-semibold text-[12px] text-capitalize p-2 text-center border bg-[#f8f8f8] border-[#CACACA]">Tipe hari</td>
            <td class="text-[#8f8f8f] font-semibold text-[12px] text-capitalize p-2 text-center border bg-[#f8f8f8] border-[#CACACA]">Jam Kerja</td>
            <td class="text-[#8f8f8f] font-semibold text-[12px] text-capitalize p-2 text-center border bg-[#f8f8f8] border-[#CACACA]">Start</td>
            <td class="text-[#8f8f8f] font-semibold text-[12px] text-capitalize p-2 text-center border bg-[#f8f8f8] border-[#CACACA]">End</td>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(item, i) in detailArr" :key="item.id || i" class="border-t" v-if="detailArr.length > 0">
            <td class="text-[12px] text-center border border-[#CACACA]">{{ i + 1 }}.</td>
            <td class="text-[12px] text-center border border-[#CACACA]">{{item.day}}</td>
            <td>
              <FieldSelect :bind="{ disabled: true, clearable: false }" :value="item.tipe_hari"
                valueField="name" displayField="name"
                :options="[ { id: 'KERJA', name: 'KERJA' }, { id: 'LIBUR', name: 'LIBUR' } ]" placeholder="" label="" :check="false" />
            </td>
            <td class="text-[12px] text-left border border-[#CACACA]">
              <FieldSelect :bind="{ disabled: true, clearable: false }" :value="item.m_jam_kerja_id"
                valueField="id" displayField="desc" :api="{
                        url: `${store.server.url_backend}/operation/m_jam_kerja`,
                        headers: { 'Content-Type': 'Application/json', Authorization: `${store.user.token_type} ${store.user.token}`},
                        params: { transform:false, join:false, selectfield:'id,waktu_akhir,waktu_mulai,this.desc' }
                    }" placeholder="" label="" fa-icon="" :check="false" />
            </td>
            <td>
              <FieldX type="time" :bind="{ readonly: true }" :value="item.waktu_mulai"
                placeholder="" label="" fa-icon="" :check="false" />
            </td>
            <td>
              <FieldX type="time" :bind="{ readonly: true }" :value="item.waktu_akhir"
                placeholder="" label="" fa-icon="" :check="false" />
            </td>
          </tr>
          <tr v-else class="text-center">
            <td colspan="6" class="py-[20px]">No data to show</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <div class="flex flex-row items-center justify-end space-x-2 p-2" v-show="actionText">
    <i class="text-gray-500 text-[12px]">Tekan CTRL + S untuk shortcut Save Data</i>
    <button
        class="bg-red-600 text-white font-semibold hover:bg-red-500 transition-transform duration-300 transform hover:-translate-y-0.5 rounded-md p-2"
        @click="onReset(true)">
        <icon fa="times" /> Reset
    </button>
    <button
        class="bg-green-600 text-white font-semibold hover:bg-green-500 transition-transform duration-300 transform hover:-translate-y-0.5 rounded-md p-2"
        @click="onSave"
        v-show="currentMenu?.can_create || currentMenu?.can_update">
        <icon fa="save" /> Simpan
    </button>
  </div>
</div>
@endverbatim
@endif
