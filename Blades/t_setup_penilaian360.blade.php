<!-- LANDING TABLE (MENU UTAMA) -->
@if(!$req->has('id'))
<div class="bg-white p-1 rounded-md min-h-[520px] border-t-10 border-gray-500">
  <div class="flex justify-between items-center px-2.5 py-1">
    <div class="flex items-center gap-x-4">
      <p>Filter Status :</p>
      <div class="flex gap-x-2">
        <button @click="filterShowData('DRAFT',1)"
          :class="activeBtn === 1 ? 'bg-gray-600 text-white hover:bg-gray-400' : 'border border-gray-600 text-gray-600 bg-white hover:bg-gray-600 hover:text-white'"
          class="duration-300 transform hover:-translate-y-0.5 rounded-md py-1 px-2 cursor-pointer">DRAFT</button>
        <div class="flex my-auto h-4 w-0.5 bg-[#6E91D1]"></div>
        <button @click="filterShowData('SURVEY',2)"
          :class="activeBtn === 2 ? 'bg-blue-600 text-white hover:bg-blue-400' : 'border border-blue-600 text-blue-600 bg-white hover:bg-blue-600 hover:text-white'"
          class="duration-300 transform hover:-translate-y-0.5 rounded-md py-1 px-2 cursor-pointer">SURVEY</button>
        <div class="flex my-auto h-4 w-0.5 bg-[#6E91D1]"></div>
        <button @click="filterShowData('POSTED',3)"
          :class="activeBtn === 3 ? 'bg-green-600 text-white hover:bg-green-400' : 'border border-green-600 text-green-600 bg-white hover:bg-green-600 hover:text-white'"
          class="duration-300 transform hover:-translate-y-0.5 rounded-md py-1 px-2 cursor-pointer">POSTED</button>
      </div>
    </div>
    <div>
      <RouterLink :to="$route.path + '/create?' + Date.now()"
        class="border border-blue-600 text-blue-600 bg-white hover:bg-blue-600 hover:text-white duration-300 transform hover:-translate-y-0.5 rounded-md py-1 px-2">
        Buat Setup Periode
      </RouterLink>
    </div>
  </div>
  <hr>
  <TableApi ref='apiTable' :api="landing.api" :columns="landing.columns" :actions="landing.actions" />
</div>
@else
 
<!-- FORM SETUP DATA (DIBUKA SAAT TAMBAH / EDIT / READ) -->
@verbatim
<div class="flex flex-col border rounded-md shadow-md md:w-full w-full p-0 bg-white border-none">
 
  <!-- Header Card -->
  <div class="bg-gray-500 text-white rounded-t-md py-2 px-4 flex justify-between items-center">
    <div class="flex items-center">
      <Icon
        fa="arrow-left"
        class="cursor-pointer mr-2 font-bold hover:text-yellow-500"
        title="Kembali"
        @click="onBack"
      />
      <div>
        <h1 class="text-20px font-bold">Setup Penilaian</h1>
        <p class="text-gray-100">Pengaturan periode penilaian, bobot relasi, &amp; persetujuan penilai</p>
      </div>
    </div>
    <div>
      <span
        class="px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider"
        :class="values.status === 'POSTED' ? 'bg-green-500 text-white' : (values.status === 'SURVEY' ? 'bg-blue-500 text-white' : 'bg-gray-200 text-gray-800')"
      >
        {{ values.status || 'DRAFT' }}
      </span>
    </div>
  </div>
 
  <div class="p-4 space-y-6">
 
    <!-- HEADER FORM: PERIODE PENILAIAN -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 bg-gray-50 p-3 rounded border">
      <div>
        <FieldX
          class="w-full !mt-1"
          :bind="{ readonly: actionText === 'Read', disabled: actionText === 'Read' }"
          :value="values.name"
          @input="v => values.name = v"
          :errorText="formErrors.name ? 'failed' : ''"
          :hints="formErrors.name"
          label="Nama Periode Penilaian"
          placeholder="Contoh: Penilaian Akhir Tahun 2026"
          fa-icon="calendar-alt"
          :check="true"
        />
      </div>
 
      <div :style="actionText === 'Read' ? 'pointer-events: none; opacity: 0.8;' : ''">
        <FieldX
          type="date"
          class="w-full !mt-1"
          :bind="{ readonly: actionText === 'Read', disabled: actionText === 'Read' }"
          :value="values.start_date"
          @input="v => values.start_date = v"
          label="Tanggal Mulai"
          :check="true"
        />
      </div>
 
      <div :style="actionText === 'Read' ? 'pointer-events: none; opacity: 0.8;' : ''">
        <FieldX
          type="date"
          class="w-full !mt-1"
          :bind="{ readonly: actionText === 'Read', disabled: actionText === 'Read' }"
          :value="values.end_date"
          @input="v => values.end_date = v"
          label="Tanggal Selesai"
          :check="true"
        />
      </div>
    </div>
 
    <!-- SECTION 1: Kriteria Relasi & Bobot Penilaian -->
    <div class="border rounded-md shadow-sm overflow-hidden">
      <div class="flex flex-wrap justify-between items-center gap-2 text-white bg-[#128AE9] px-4 py-2">
        <h2 class="font-semibold flex items-center gap-2">
          <Icon fa="sliders-h" /> 1. Aturan &amp; Bobot Penilaian
        </h2>
        <span class="text-xs bg-white/20 px-2.5 py-0.5 rounded text-white font-semibold">
          Total: {{ totalWeight }}%
        </span>
      </div>
 
      <div class="p-4 bg-gray-50/50 space-y-3">
        <div class="flex flex-wrap justify-between items-center gap-2">
          <p class="text-gray-600 font-medium text-xs">
            Aktifkan relasi penilai dan atur bobotnya (total <strong>100%</strong>):
          </p>
          <button
            v-if="actionText !== 'Read'"
            type="button"
            @click="distributeWeightsEvenly"
            class="border border-blue-600 text-blue-600 bg-white hover:bg-blue-600 hover:text-white duration-200 text-xs font-semibold cursor-pointer"
            style="padding: 4px 12px; border-radius: 6px;"
          >
            Bagi Rata (100%)
          </button>
        </div>
 
        <div :style="actionText === 'Read' ? 'pointer-events: none; opacity: 0.85;' : ''">
          <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
            <!-- 1. SELF -->
            <div
              class="bg-white border rounded transition shadow-sm flex flex-col justify-between"
              :class="rules.SELF ? 'border-blue-300' : 'border-gray-200 opacity-75'"
              style="padding: 12px;"
            >
              <label class="flex items-start gap-2 cursor-pointer">
                <input type="checkbox" v-model="rules.SELF" class="mt-1 rounded text-blue-600 focus:ring-blue-500 w-4 h-4" />
                <div>
                  <div class="font-semibold text-gray-800 text-xs">1. Self Assessment (SELF)</div>
                  <div class="text-xs text-gray-500">Menilai diri sendiri</div>
                </div>
              </label>
              <div class="flex items-center justify-between border-t border-gray-100" style="margin-top: 10px; padding-top: 8px;">
                <span class="text-xs text-gray-600 font-medium">Bobot:</span>
                <div class="flex items-center gap-1">
                  <input
                    type="number"
                    min="0"
                    max="100"
                    step="1"
                    v-model.number="weights.SELF"
                    :disabled="!rules.SELF || actionText === 'Read'"
                    class="border border-gray-300 rounded text-xs text-right font-bold bg-white focus:border-blue-500 focus:outline-none"
                    style="width: 68px; padding: 4px 8px;"
                  />
                  <span class="text-xs font-bold text-gray-600">%</span>
                </div>
              </div>
            </div>

            <!-- 2. PEER -->
            <div
              class="bg-white border rounded transition shadow-sm flex flex-col justify-between"
              :class="rules.PEER ? 'border-blue-300' : 'border-gray-200 opacity-75'"
              style="padding: 12px;"
            >
              <label class="flex items-start gap-2 cursor-pointer">
                <input type="checkbox" v-model="rules.PEER" class="mt-1 rounded text-blue-600 focus:ring-blue-500 w-4 h-4" />
                <div>
                  <div class="font-semibold text-gray-800 text-xs">2. Rekan Sedivisi (PEER)</div>
                  <div class="text-xs text-gray-500">Rekan dalam 1 divisi</div>
                </div>
              </label>
              <div class="flex items-center justify-between border-t border-gray-100" style="margin-top: 10px; padding-top: 8px;">
                <span class="text-xs text-gray-600 font-medium">Bobot:</span>
                <div class="flex items-center gap-1">
                  <input
                    type="number"
                    min="0"
                    max="100"
                    step="1"
                    v-model.number="weights.PEER"
                    :disabled="!rules.PEER || actionText === 'Read'"
                    class="border border-gray-300 rounded text-xs text-right font-bold bg-white focus:border-blue-500 focus:outline-none"
                    style="width: 68px; padding: 4px 8px;"
                  />
                  <span class="text-xs font-bold text-gray-600">%</span>
                </div>
              </div>
            </div>

            <!-- 3. MANAGER -->
            <div
              class="bg-white border rounded transition shadow-sm flex flex-col justify-between"
              :class="rules.MANAGER ? 'border-blue-300' : 'border-gray-200 opacity-75'"
              style="padding: 12px;"
            >
              <label class="flex items-start gap-2 cursor-pointer">
                <input type="checkbox" v-model="rules.MANAGER" class="mt-1 rounded text-blue-600 focus:ring-blue-500 w-4 h-4" />
                <div>
                  <div class="font-semibold text-gray-800 text-xs">3. Dinilai Bawahan (MANAGER)</div>
                  <div class="text-xs text-gray-500">Bawahan menilai atasan</div>
                </div>
              </label>
              <div class="flex items-center justify-between border-t border-gray-100" style="margin-top: 10px; padding-top: 8px;">
                <span class="text-xs text-gray-600 font-medium">Bobot:</span>
                <div class="flex items-center gap-1">
                  <input
                    type="number"
                    min="0"
                    max="100"
                    step="1"
                    v-model.number="weights.MANAGER"
                    :disabled="!rules.MANAGER || actionText === 'Read'"
                    class="border border-gray-300 rounded text-xs text-right font-bold bg-white focus:border-blue-500 focus:outline-none"
                    style="width: 68px; padding: 4px 8px;"
                  />
                  <span class="text-xs font-bold text-gray-600">%</span>
                </div>
              </div>
            </div>

            <!-- 4. SUBORDINATE -->
            <div
              class="bg-white border rounded transition shadow-sm flex flex-col justify-between"
              :class="rules.SUBORDINATE ? 'border-blue-300' : 'border-gray-200 opacity-75'"
              style="padding: 12px;"
            >
              <label class="flex items-start gap-2 cursor-pointer">
                <input type="checkbox" v-model="rules.SUBORDINATE" class="mt-1 rounded text-blue-600 focus:ring-blue-500 w-4 h-4" />
                <div>
                  <div class="font-semibold text-gray-800 text-xs">4. Dinilai Atasan (SUBORDINATE)</div>
                  <div class="text-xs text-gray-500">Atasan menilai anggota tim</div>
                </div>
              </label>
              <div class="flex items-center justify-between border-t border-gray-100" style="margin-top: 10px; padding-top: 8px;">
                <span class="text-xs text-gray-600 font-medium">Bobot:</span>
                <div class="flex items-center gap-1">
                  <input
                    type="number"
                    min="0"
                    max="100"
                    step="1"
                    v-model.number="weights.SUBORDINATE"
                    :disabled="!rules.SUBORDINATE || actionText === 'Read'"
                    class="border border-gray-300 rounded text-xs text-right font-bold bg-white focus:border-blue-500 focus:outline-none"
                    style="width: 68px; padding: 4px 8px;"
                  />
                  <span class="text-xs font-bold text-gray-600">%</span>
                </div>
              </div>
            </div>

            <!-- 5. CROSS_DEPARTMENT -->
            <div
              class="bg-white border rounded transition shadow-sm flex flex-col justify-between"
              :class="rules.CROSS_DEPARTMENT ? 'border-blue-300' : 'border-gray-200 opacity-75'"
              style="padding: 12px;"
            >
              <label class="flex items-start gap-2 cursor-pointer">
                <input type="checkbox" v-model="rules.CROSS_DEPARTMENT" class="mt-1 rounded text-blue-600 focus:ring-blue-500 w-4 h-4" />
                <div>
                  <div class="font-semibold text-gray-800 text-xs">5. Lintas Departemen (CROSS_DEPT)</div>
                  <div class="text-xs text-gray-500">Rekan lintas divisi</div>
                </div>
              </label>
              <div class="flex items-center justify-between border-t border-gray-100" style="margin-top: 10px; padding-top: 8px;">
                <span class="text-xs text-gray-600 font-medium">Bobot:</span>
                <div class="flex items-center gap-1">
                  <input
                    type="number"
                    min="0"
                    max="100"
                    step="1"
                    v-model.number="weights.CROSS_DEPARTMENT"
                    :disabled="!rules.CROSS_DEPARTMENT || actionText === 'Read'"
                    class="border border-gray-300 rounded text-xs text-right font-bold bg-white focus:border-blue-500 focus:outline-none"
                    style="width: 68px; padding: 4px 8px;"
                  />
                  <span class="text-xs font-bold text-gray-600">%</span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Bar Status Total Bobot -->
        <div
          class="flex flex-wrap justify-between items-center gap-2 border text-xs"
          :class="isWeightValid ? 'bg-emerald-50 border-emerald-300 text-emerald-800' : 'bg-red-50 border-red-300 text-red-700'"
          style="padding: 8px 12px; border-radius: 6px; margin-top: 12px;"
        >
          <span class="font-semibold">
            <span v-if="isWeightValid">&#10003; Bobot valid (100%)</span>
            <span v-else>&#9888; Bobot belum 100% ({{ totalWeight }}%)</span>
          </span>
          <span class="font-bold">{{ totalWeight }}% / 100%</span>
        </div>
      </div>
    </div>
 
    <!-- SECTION 2: Setup Per Karyawan Yang Dinilai -->
    <div class="border rounded-md shadow-sm overflow-hidden bg-white">
      <div class="flex flex-wrap justify-between items-center gap-2 text-white bg-[#128AE9] px-4 py-2">
        <h2 class="font-semibold flex items-center gap-2">
          <Icon fa="user-check" /> 2. Setup Karyawan Dinilai
        </h2>
        <div class="flex flex-wrap items-center gap-2" v-if="actionText !== 'Read'">
          <button
            type="button"
            @click="onPullSurveyResults"
            class="bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-1.5 rounded font-semibold flex items-center gap-1.5 transition shadow cursor-pointer text-xs"
          >
            <Icon fa="download" /> Tarik Survey
          </button>
          <button
            type="button"
            @click="onGenerateAllAuto"
            class="bg-amber-500 hover:bg-amber-600 text-white px-3 py-1.5 rounded font-semibold flex items-center gap-1.5 transition shadow cursor-pointer text-xs"
          >
            <Icon fa="sync" /> Generate Jabatan
          </button>
        </div>
      </div>
 
      <div class="p-4 space-y-4">
 
        <!-- Step A: Pilih Karyawan Yang Dinilai -->
        <div class="bg-blue-50/60 p-3 rounded border border-blue-200">
          <div class="font-bold text-blue-800 mb-2 flex items-center gap-1">
            <Icon fa="user" /> Karyawan Yang Dinilai:
          </div>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div class="col-span-2" :style="actionText === 'Read' ? 'pointer-events: none; opacity: 0.8;' : ''">
              <FieldPopup
                class="w-full"
                :bind="{ readonly: false }"
                :value="currentEvaluatee.id"
                @input="v => currentEvaluatee.id = v"
                @update:valueFull="onEvaluateeSelectedMain"
                valueField="id"
                displayField="nama_lengkap"
                label="Nama Karyawan"
                placeholder="Pilih karyawan..."
                :api="apiKaryAll"
                :check="false"
                :columns="[
                  { headerName: 'No', valueGetter: (p) => p.node.rowIndex + 1, width: 50 },
                  { field: 'kode', headerName: 'Kode', width: 90 },
                  { field: 'nama_lengkap', headerName: 'Nama Karyawan', flex: 1 },
                  { field: 'm_posisi.name', headerName: 'Posisi', flex: 1 },
                  { field: 'm_divisi.name_old', headerName: 'Divisi', flex: 1 }
                ]"
              />
            </div>
 
            <div class="flex flex-col justify-end">
              <div v-if="currentEvaluatee.nama" class="bg-white p-2 border rounded">
                <span class="font-bold text-gray-700">{{ currentEvaluatee.nama }}</span>
                <div class="text-sm text-gray-500">{{ currentEvaluatee.posisi }} &bull; {{ currentEvaluatee.divisi }}</div>
              </div>
            </div>
          </div>
        </div>
 
        <!-- Step B: Daftar Penilai -->
        <div v-if="currentEvaluatee.id" class="border rounded p-3 bg-gray-50/40">
          <div class="flex flex-wrap justify-between items-center gap-2 mb-2">
            <label class="font-bold text-gray-700">
              Penilai untuk <span class="text-blue-600">{{ currentEvaluatee.nama }}</span>:
            </label>
            <button
              v-if="actionText !== 'Read'"
              type="button"
              @click="onAddEvaluatorModal"
              class="bg-blue-600 hover:bg-blue-700 text-white px-2.5 py-1 rounded font-semibold flex items-center gap-1 transition cursor-pointer text-xs"
            >
              <Icon fa="plus" /> Tambah Penilai
            </button>
          </div>
 
          <!-- Mini Table Evaluators -->
          <div class="overflow-x-auto border rounded bg-white">
            <table class="w-full text-left text-xs">
              <thead class="bg-gray-100 text-gray-700 font-semibold border-b">
                <tr>
                  <th class="p-2 border-r text-center w-10">No</th>
                  <th class="p-2 border-r">Penilai</th>
                  <th class="p-2 border-r">Divisi</th>
                  <th class="p-2 border-r text-center w-40">Hubungan</th>
                  <th class="p-2 border-r text-center w-40">Sumber</th>
                  <th v-if="actionText !== 'Read'" class="p-2 text-center w-24">ACC</th>
                </tr>
              </thead>
              <tbody class="divide-y">
                <tr v-if="currentEvaluators.length === 0">
                  <td :colspan="actionText !== 'Read' ? 6 : 5" class="p-4 text-center text-gray-400 italic">
                    Belum ada penilai.
                  </td>
                </tr>
                <tr
                  v-for="(ev, eIdx) in currentEvaluators"
                  :key="`ev-${eIdx}`"
                  :class="ev.approval_status === 'REJECTED' ? 'bg-red-50/50 opacity-70' : 'hover:bg-gray-50'"
                >
                  <td class="p-2 border-r text-center">{{ eIdx + 1 }}</td>
                  <td class="p-2 border-r font-medium text-gray-800">{{ ev.nama }}</td>
                  <td class="p-2 border-r text-gray-500">{{ ev.divisi || '-' }}</td>
                  <td class="p-2 border-r text-center">
                    <span class="px-2 py-0.5 text-[11px] rounded-full font-bold bg-blue-100 text-blue-700 border border-blue-300">
                      {{ ev.relationship_type }}
                    </span>
                  </td>
                  <td class="p-2 border-r text-center">
                    <span
                      class="px-2 py-0.5 rounded text-[11px] font-semibold"
                      :class="String(ev.source || '').startsWith('Survey') ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-700'"
                    >
                      {{ ev.source || 'Manual / Sistem' }}
                    </span>
                  </td>
                  <td v-if="actionText !== 'Read'" class="p-2 text-center">
                    <div class="inline-flex items-center gap-1">
                      <button
                        type="button"
                        @click="ev.approval_status = 'APPROVED'"
                        :class="ev.approval_status === 'APPROVED'
                          ? 'bg-emerald-600 text-white'
                          : 'border border-emerald-600 text-emerald-600 bg-white hover:bg-emerald-600 hover:text-white'"
                        class="text-xs cursor-pointer duration-150"
                        style="width: 26px; height: 24px; border-radius: 5px;"
                        title="ACC"
                      >
                        <Icon fa="check" />
                      </button>
                      <button
                        type="button"
                        @click="ev.approval_status = 'REJECTED'"
                        :class="ev.approval_status === 'REJECTED'
                          ? 'bg-red-600 text-white'
                          : 'border border-red-500 text-red-600 bg-white hover:bg-red-600 hover:text-white'"
                        class="text-xs cursor-pointer duration-150"
                        style="width: 26px; height: 24px; border-radius: 5px;"
                        title="Tolak"
                      >
                        <Icon fa="times" />
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
 
          <div class="mt-3 text-right" v-if="actionText !== 'Read'">
            <button
              type="button"
              @click="onCommitEvaluateeSetup"
              class="bg-green-600 hover:bg-green-700 text-white px-3 py-1.5 rounded font-bold inline-flex items-center gap-1 shadow cursor-pointer text-xs"
            >
              <Icon fa="check" /> Simpan ke Ringkasan
            </button>
          </div>
        </div>
 
      </div>
    </div>
 
    <!-- SECTION 3: Ringkasan Hasil Survey & Matriks Penilaian -->
    <div class="border rounded-md shadow-sm overflow-hidden">
      <div class="flex flex-wrap justify-between items-center gap-2 text-white bg-[#128AE9] px-4 py-2">
        <h2 class="font-semibold flex items-center gap-2">
          <Icon fa="users-cog" />
          3. Ringkasan Survey &amp; Matriks Penilaian
        </h2>
        <div class="flex flex-wrap items-center gap-1.5 text-xs">
          <span class="bg-white/20 px-2 py-0.5 rounded text-white font-semibold">
            Survey: {{ surveySubmissions.length }}
          </span>
          <span class="bg-emerald-500/90 px-2 py-0.5 rounded text-white font-semibold">
            ACC: {{ approvalSummary.approved }}
          </span>
          <span class="bg-amber-500/90 px-2 py-0.5 rounded text-white font-semibold">
            Pending: {{ approvalSummary.pending }}
          </span>
          <span class="bg-red-500/90 px-2 py-0.5 rounded text-white font-semibold">
            Tolak: {{ approvalSummary.rejected }}
          </span>
        </div>
      </div>

      <div class="p-4 bg-white">
        <!-- Toolbar Switch Tab, Search, & Expand/Collapse -->
        <div class="flex flex-wrap justify-between items-center gap-2 mb-3 pb-2 border-b border-gray-200">
          <div class="flex items-center gap-2">
            <button
              type="button"
              @click="switchViewMode('SURVEY')"
              :class="viewMode === 'SURVEY'
                ? 'bg-emerald-600 text-white font-semibold shadow-sm'
                : 'border border-emerald-600 text-emerald-700 bg-white hover:bg-emerald-600 hover:text-white'"
              class="duration-200 rounded-md py-1.5 px-3 text-xs cursor-pointer flex items-center gap-1.5"
            >
              <Icon fa="poll-h" /> Hasil Survey
              <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold" :class="viewMode === 'SURVEY' ? 'bg-white/25 text-white' : 'bg-emerald-100 text-emerald-800'">
                {{ surveySubmissions.length }}
              </span>
            </button>

            <div class="flex my-auto h-4 w-0.5 bg-[#6E91D1]"></div>

            <button
              type="button"
              @click="switchViewMode('FINAL')"
              :class="viewMode === 'FINAL'
                ? 'bg-blue-600 text-white font-semibold shadow-sm'
                : 'border border-blue-600 text-blue-700 bg-white hover:bg-blue-600 hover:text-white'"
              class="duration-200 rounded-md py-1.5 px-3 text-xs cursor-pointer flex items-center gap-1.5"
            >
              <Icon fa="sitemap" /> Matriks Final
              <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold" :class="viewMode === 'FINAL' ? 'bg-white/25 text-white' : 'bg-blue-100 text-blue-800'">
                {{ groupedFinalEvaluatees.length }}
              </span>
            </button>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <select
              v-model="selectedCabang"
              class="border border-gray-300 rounded-md text-xs bg-white text-gray-700 focus:border-blue-500 focus:outline-none cursor-pointer"
              style="height: 30px; padding: 0 10px; min-width: 150px;"
            >
              <option value="">Semua Cabang</option>
              <option v-for="cab in cabangOptions" :key="cab" :value="cab">
                {{ cab }}
              </option>
            </select>

            <div class="relative">
              <input
                type="text"
                v-model="searchRingkasan"
                placeholder="Cari karyawan / divisi..."
                class="border border-gray-300 rounded-md text-xs bg-white focus:border-blue-500 focus:outline-none"
                style="width: 220px; padding: 6px 28px 6px 12px;"
              />
              <button
                v-if="searchRingkasan"
                type="button"
                @click="searchRingkasan = ''"
                class="text-gray-400 hover:text-gray-600 cursor-pointer"
                style="position: absolute; right: 8px; top: 50%; transform: translateY(-50%);"
                title="Reset"
              >
                &times;
              </button>
            </div>

            <button
              v-if="actionText !== 'Read' && viewMode === 'FINAL' && approvalSummary.pending > 0"
              type="button"
              @click="approveAllAssignments"
              class="bg-emerald-600 hover:bg-emerald-700 text-white duration-200 rounded-md py-1 px-3 text-xs font-semibold flex items-center gap-1 cursor-pointer"
            >
              <Icon fa="check-double" /> ACC Semua ({{ approvalSummary.pending }})
            </button>

            <template v-if="(viewMode === 'SURVEY' && filteredSurveySubmissions.length) || (viewMode === 'FINAL' && groupedFinalEvaluatees.length)">
              <button
                type="button"
                @click="expandAll"
                class="border border-blue-600 text-blue-600 bg-white hover:bg-blue-600 hover:text-white duration-200 rounded-md py-1 px-2.5 text-xs font-semibold flex items-center gap-1 cursor-pointer"
              >
                <Icon fa="chevron-down" /> Buka
              </button>
              <button
                type="button"
                @click="collapseAll"
                class="border border-gray-600 text-gray-600 bg-white hover:bg-gray-600 hover:text-white duration-200 rounded-md py-1 px-2.5 text-xs font-semibold flex items-center gap-1 cursor-pointer"
              >
                <Icon fa="chevron-up" /> Tutup
              </button>
            </template>
          </div>
        </div>

        <!-- TAB 1: REKAP HASIL SURVEY PER PENGISI (Dengan Aksi ACC / Tolak Langsung) -->
        <div v-if="viewMode === 'SURVEY'" class="overflow-x-auto border rounded">
          <table class="w-full text-left border-collapse text-xs">
            <thead class="bg-gray-100 text-gray-700 font-semibold border-b">
              <tr>
                <th class="p-2 border-r text-center w-12">No</th>
                <th class="p-2 border-r">Pengisi Survey</th>
                <th class="p-2 border-r text-center w-28">Tanggal</th>
                <th class="p-2 border-r text-center w-32">Menilai Dia</th>
                <th class="p-2 border-r text-center w-32">Dia Menilai</th>
                <th class="p-2 border-r">Catatan</th>
                <th v-if="actionText !== 'Read'" class="p-2 text-center w-24">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="filteredSurveySubmissions.length === 0">
                <td :colspan="actionText !== 'Read' ? 7 : 6" class="p-6 text-center text-gray-400 italic">
                  Belum ada data survey. Klik "Tarik Survey" di Section 2.
                </td>
              </tr>

              <template v-for="(srv, sIdx) in filteredSurveySubmissions" :key="`srv-${srv.survey_id}`">
                <tr class="hover:bg-emerald-50/40 transition cursor-pointer border-t" @click="toggleGroup('SURVEY', srv.survey_id)">
                  <td class="p-2 border-r text-center font-medium text-gray-500">{{ sIdx + 1 }}</td>
                  <td class="p-2 border-r">
                    <div class="flex items-center gap-2">
                      <Icon :fa="expandedGroups[`SURVEY-${srv.survey_id}`] ? 'chevron-down' : 'chevron-right'" class="text-gray-400" />
                      <div>
                        <div class="font-semibold text-emerald-700">{{ srv.kary_nama }}</div>
                        <div class="text-[11px] text-gray-500">
                          {{ srv.kary_divisi || '-' }}
                          <span v-if="srv.kary_cabang"> &bull; {{ srv.kary_cabang }}</span>
                        </div>
                      </div>
                    </div>
                  </td>
                  <td class="p-2 border-r text-center text-gray-600">{{ srv.tanggal }}</td>
                  <td class="p-2 border-r text-center">
                    <span class="px-2.5 py-0.5 rounded-full font-bold bg-blue-100 text-blue-700 border border-blue-300">
                      {{ srv.incomingList.length }} orang
                    </span>
                  </td>
                  <td class="p-2 border-r text-center">
                    <span class="px-2.5 py-0.5 rounded-full font-bold bg-teal-100 text-teal-700 border border-teal-300">
                      {{ srv.outgoingList.length }} orang
                    </span>
                  </td>
                  <td class="p-2 border-r text-gray-600 italic">{{ srv.catatan || '-' }}</td>
                  <td v-if="actionText !== 'Read'" class="p-2 text-center" @click.stop>
                    <div class="inline-flex items-center gap-1">
                      <button
                        type="button"
                        @click="setSurveyGroupApproval(srv, 'APPROVED')"
                        class="border border-emerald-600 text-emerald-600 bg-white hover:bg-emerald-600 hover:text-white text-xs cursor-pointer duration-150"
                        style="width: 28px; height: 26px; border-radius: 5px;"
                        title="ACC Semua Usulan Pengisi Ini"
                      >
                        <Icon fa="check" />
                      </button>
                      <button
                        type="button"
                        @click="setSurveyGroupApproval(srv, 'REJECTED')"
                        class="border border-red-500 text-red-600 bg-white hover:bg-red-600 hover:text-white text-xs cursor-pointer duration-150"
                        style="width: 28px; height: 26px; border-radius: 5px;"
                        title="Tolak Semua Usulan Pengisi Ini"
                      >
                        <Icon fa="times" />
                      </button>
                    </div>
                  </td>
                </tr>

                <tr v-if="expandedGroups[`SURVEY-${srv.survey_id}`]" class="bg-gray-50/80">
                  <td></td>
                  <td :colspan="actionText !== 'Read' ? 6 : 5" class="p-3 space-y-3">
                    <!-- A. Penilai untuk pengisi survey -->
                    <div class="border rounded bg-white overflow-hidden">
                      <div class="bg-blue-50 px-3 py-1.5 border-b border-blue-200 font-bold text-blue-800 text-[11px]">
                        A. Penilai untuk {{ srv.kary_nama }} ({{ srv.incomingList.length }})
                      </div>
                      <table class="w-full text-left text-xs">
                        <thead class="bg-gray-100 text-gray-600 font-semibold border-b">
                          <tr>
                            <th class="p-1.5 border-r text-center w-10">No</th>
                            <th class="p-1.5 border-r">Nama Penilai</th>
                            <th class="p-1.5 border-r">Divisi</th>
                            <th class="p-1.5 border-r text-center w-36">Kategori</th>
                            <th class="p-1.5 border-r">Alasan</th>
                            <th class="p-1.5 border-r text-center w-24">Status</th>
                            <th v-if="actionText !== 'Read'" class="p-1.5 text-center w-24">Aksi</th>
                          </tr>
                        </thead>
                        <tbody class="divide-y">
                          <tr v-if="srv.incomingList.length === 0">
                            <td :colspan="actionText !== 'Read' ? 7 : 6" class="p-3 text-center text-gray-400 italic">Kosong.</td>
                          </tr>
                          <tr
                            v-for="(inc, i) in srv.incomingList"
                            :key="`inc-${inc.detail_id}-${i}`"
                            :class="getSurveyItemStatus(srv, inc, 'INCOMING') === 'REJECTED' ? 'bg-red-50/50 text-gray-400' : ''"
                          >
                            <td class="p-1.5 border-r text-center text-gray-500">{{ i + 1 }}</td>
                            <td class="p-1.5 border-r font-semibold" :class="getSurveyItemStatus(srv, inc, 'INCOMING') === 'REJECTED' ? 'line-through text-gray-500' : 'text-gray-800'">
                              {{ inc.kary_nama }}
                            </td>
                            <td class="p-1.5 border-r text-gray-500">{{ inc.kary_divisi }}</td>
                            <td class="p-1.5 border-r text-center">
                              <span class="px-2 py-0.5 text-[11px] rounded-full font-bold bg-blue-100 text-blue-700">
                                {{ inc.hubungan_usulan }}
                              </span>
                            </td>
                            <td class="p-1.5 border-r text-gray-700">{{ inc.alasan }}</td>
                            <td class="p-1.5 border-r text-center">
                              <span
                                v-if="getSurveyItemStatus(srv, inc, 'INCOMING') === 'APPROVED'"
                                class="px-2 py-0.5 text-[11px] rounded-full font-bold border bg-emerald-100 text-emerald-700 border-emerald-300"
                              >
                                ACC
                              </span>
                              <span
                                v-else-if="getSurveyItemStatus(srv, inc, 'INCOMING') === 'REJECTED'"
                                class="px-2 py-0.5 text-[11px] rounded-full font-bold border bg-red-100 text-red-700 border-red-300"
                              >
                                Tolak
                              </span>
                              <span
                                v-else
                                class="px-2 py-0.5 text-[11px] rounded-full font-bold border bg-amber-100 text-amber-700 border-amber-300"
                              >
                                Pending
                              </span>
                            </td>
                            <td v-if="actionText !== 'Read'" class="p-1.5 text-center">
                              <div class="inline-flex items-center gap-1">
                                <button
                                  type="button"
                                  @click="setSurveyDetailApproval(srv, inc, 'INCOMING', 'APPROVED')"
                                  :class="getSurveyItemStatus(srv, inc, 'INCOMING') === 'APPROVED'
                                    ? 'bg-emerald-600 text-white'
                                    : 'border border-emerald-600 text-emerald-600 bg-white hover:bg-emerald-600 hover:text-white'"
                                  class="text-xs cursor-pointer duration-150"
                                  style="width: 26px; height: 24px; border-radius: 5px;"
                                  title="ACC"
                                >
                                  <Icon fa="check" />
                                </button>
                                <button
                                  type="button"
                                  @click="setSurveyDetailApproval(srv, inc, 'INCOMING', 'REJECTED')"
                                  :class="getSurveyItemStatus(srv, inc, 'INCOMING') === 'REJECTED'
                                    ? 'bg-red-600 text-white'
                                    : 'border border-red-500 text-red-600 bg-white hover:bg-red-600 hover:text-white'"
                                  class="text-xs cursor-pointer duration-150"
                                  style="width: 26px; height: 24px; border-radius: 5px;"
                                  title="Tolak"
                                >
                                  <Icon fa="times" />
                                </button>
                              </div>
                            </td>
                          </tr>
                        </tbody>
                      </table>
                    </div>

                    <!-- B. Dinilai oleh pengisi survey -->
                    <div class="border rounded bg-white overflow-hidden">
                      <div class="bg-teal-50 px-3 py-1.5 border-b border-teal-200 font-bold text-teal-800 text-[11px]">
                        B. Dinilai oleh {{ srv.kary_nama }} ({{ srv.outgoingList.length }})
                      </div>
                      <table class="w-full text-left text-xs">
                        <thead class="bg-gray-100 text-gray-600 font-semibold border-b">
                          <tr>
                            <th class="p-1.5 border-r text-center w-10">No</th>
                            <th class="p-1.5 border-r">Karyawan Dinilai</th>
                            <th class="p-1.5 border-r">Divisi</th>
                            <th class="p-1.5 border-r text-center w-36">Kategori</th>
                            <th class="p-1.5 border-r">Alasan</th>
                            <th class="p-1.5 border-r text-center w-24">Status</th>
                            <th v-if="actionText !== 'Read'" class="p-1.5 text-center w-24">Aksi</th>
                          </tr>
                        </thead>
                        <tbody class="divide-y">
                          <tr v-if="srv.outgoingList.length === 0">
                            <td :colspan="actionText !== 'Read' ? 7 : 6" class="p-3 text-center text-gray-400 italic">Kosong.</td>
                          </tr>
                          <tr
                            v-for="(out, i) in srv.outgoingList"
                            :key="`out-${out.detail_id}-${i}`"
                            :class="getSurveyItemStatus(srv, out, 'OUTGOING') === 'REJECTED' ? 'bg-red-50/50 text-gray-400' : ''"
                          >
                            <td class="p-1.5 border-r text-center text-gray-500">{{ i + 1 }}</td>
                            <td class="p-1.5 border-r font-semibold" :class="getSurveyItemStatus(srv, out, 'OUTGOING') === 'REJECTED' ? 'line-through text-gray-500' : 'text-gray-800'">
                              {{ out.kary_nama }}
                            </td>
                            <td class="p-1.5 border-r text-gray-500">{{ out.kary_divisi }}</td>
                            <td class="p-1.5 border-r text-center">
                              <span class="px-2 py-0.5 text-[11px] rounded-full font-bold bg-teal-100 text-teal-700">
                                {{ out.hubungan_usulan }}
                              </span>
                            </td>
                            <td class="p-1.5 border-r text-gray-700">{{ out.alasan }}</td>
                            <td class="p-1.5 border-r text-center">
                              <span
                                v-if="getSurveyItemStatus(srv, out, 'OUTGOING') === 'APPROVED'"
                                class="px-2 py-0.5 text-[11px] rounded-full font-bold border bg-emerald-100 text-emerald-700 border-emerald-300"
                              >
                                ACC
                              </span>
                              <span
                                v-else-if="getSurveyItemStatus(srv, out, 'OUTGOING') === 'REJECTED'"
                                class="px-2 py-0.5 text-[11px] rounded-full font-bold border bg-red-100 text-red-700 border-red-300"
                              >
                                Tolak
                              </span>
                              <span
                                v-else
                                class="px-2 py-0.5 text-[11px] rounded-full font-bold border bg-amber-100 text-amber-700 border-amber-300"
                              >
                                Pending
                              </span>
                            </td>
                            <td v-if="actionText !== 'Read'" class="p-1.5 text-center">
                              <div class="inline-flex items-center gap-1">
                                <button
                                  type="button"
                                  @click="setSurveyDetailApproval(srv, out, 'OUTGOING', 'APPROVED')"
                                  :class="getSurveyItemStatus(srv, out, 'OUTGOING') === 'APPROVED'
                                    ? 'bg-emerald-600 text-white'
                                    : 'border border-emerald-600 text-emerald-600 bg-white hover:bg-emerald-600 hover:text-white'"
                                  class="text-xs cursor-pointer duration-150"
                                  style="width: 26px; height: 24px; border-radius: 5px;"
                                  title="ACC"
                                >
                                  <Icon fa="check" />
                                </button>
                                <button
                                  type="button"
                                  @click="setSurveyDetailApproval(srv, out, 'OUTGOING', 'REJECTED')"
                                  :class="getSurveyItemStatus(srv, out, 'OUTGOING') === 'REJECTED'
                                    ? 'bg-red-600 text-white'
                                    : 'border border-red-500 text-red-600 bg-white hover:bg-red-600 hover:text-white'"
                                  class="text-xs cursor-pointer duration-150"
                                  style="width: 26px; height: 24px; border-radius: 5px;"
                                  title="Tolak"
                                >
                                  <Icon fa="times" />
                                </button>
                              </div>
                            </td>
                          </tr>
                        </tbody>
                      </table>
                    </div>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>

        <!-- TAB 2: MATRIKS FINAL KESELURUHAN (Minimalis: Ikon Centang / Silang) -->
        <div v-else class="overflow-x-auto border rounded">
          <table class="w-full text-left border-collapse text-xs">
            <thead class="bg-gray-100 text-gray-700 font-semibold border-b">
              <tr>
                <th class="p-2 border-r text-center w-12">No</th>
                <th class="p-2 border-r">Karyawan Dinilai</th>
                <th class="p-2 border-r text-center w-28">ACC</th>
                <th class="p-2 border-r">Hubungan</th>
                <th v-if="actionText !== 'Read'" class="p-2 text-center w-24">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="groupedFinalEvaluatees.length === 0">
                <td :colspan="actionText !== 'Read' ? 5 : 4" class="p-6 text-center text-gray-400 italic">
                  Belum ada data penilaian. Klik "Tarik Survey" atau "Generate Jabatan".
                </td>
              </tr>

              <template v-for="(g, gIdx) in groupedFinalEvaluatees" :key="`grp-${g.evaluatee_id}`">
                <tr class="hover:bg-blue-50/40 transition cursor-pointer border-t" @click="toggleGroup('FINAL', g.evaluatee_id)">
                  <td class="p-2 border-r text-center font-medium text-gray-500">{{ gIdx + 1 }}</td>
                  <td class="p-2 border-r">
                    <div class="flex items-center gap-2">
                      <Icon :fa="expandedGroups[`FINAL-${g.evaluatee_id}`] ? 'chevron-down' : 'chevron-right'" class="text-gray-400" />
                      <div>
                        <div class="font-semibold text-blue-700">{{ g.evaluatee_nama }}</div>
                        <div class="text-[11px] text-gray-500">
                          {{ g.evaluatee_divisi || '-' }}
                          <span v-if="g.evaluatee_cabang"> &bull; {{ g.evaluatee_cabang }}</span>
                        </div>
                      </div>
                    </div>
                  </td>
                  <td class="p-2 border-r text-center">
                    <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-bold border border-emerald-300">
                      {{ g.approvedCount }} / {{ g.items.length }}
                    </span>
                  </td>
                  <td class="p-2 border-r">
                    <div class="flex flex-wrap gap-1">
                      <span
                        v-for="(cnt, type) in g.counts"
                        :key="type"
                        class="px-2 py-0.5 text-[11px] rounded-full font-bold bg-gray-100 text-gray-700 border border-gray-300"
                      >
                        {{ type }}: {{ cnt }}
                      </span>
                    </div>
                  </td>
                  <td v-if="actionText !== 'Read'" class="p-2 text-center" @click.stop>
                    <div class="inline-flex items-center gap-1">
                      <button
                        type="button"
                        @click="setGroupApproval(g, 'APPROVED')"
                        class="border border-emerald-600 text-emerald-600 bg-white hover:bg-emerald-600 hover:text-white text-xs cursor-pointer duration-150"
                        style="width: 28px; height: 26px; border-radius: 5px;"
                        title="ACC Semua"
                      >
                        <Icon fa="check" />
                      </button>
                      <button
                        type="button"
                        @click="setGroupApproval(g, 'REJECTED')"
                        class="border border-red-500 text-red-600 bg-white hover:bg-red-600 hover:text-white text-xs cursor-pointer duration-150"
                        style="width: 28px; height: 26px; border-radius: 5px;"
                        title="Tolak Semua"
                      >
                        <Icon fa="times" />
                      </button>
                    </div>
                  </td>
                </tr>

                <tr v-if="expandedGroups[`FINAL-${g.evaluatee_id}`]" class="bg-gray-50/70">
                  <td></td>
                  <td :colspan="actionText !== 'Read' ? 4 : 3" class="p-2">
                    <table class="w-full text-left text-xs border rounded bg-white">
                      <thead class="bg-gray-100 text-gray-600 font-semibold">
                        <tr>
                          <th class="p-1.5 border-r text-center w-10">No</th>
                          <th class="p-1.5 border-r">Penilai</th>
                          <th class="p-1.5 border-r text-center w-36">Hubungan</th>
                          <th class="p-1.5 border-r text-center w-44">Sumber</th>
                          <th class="p-1.5 border-r text-center w-24">Status</th>
                          <th v-if="actionText !== 'Read'" class="p-1.5 text-center w-24">Aksi</th>
                        </tr>
                      </thead>
                      <tbody class="divide-y">
                        <tr
                          v-for="(row, i) in g.items"
                          :key="`d-${row.evaluator_id}-${row.relationship_type}-${i}`"
                          :class="row.approval_status === 'REJECTED' ? 'bg-red-50/50 text-gray-400' : ''"
                        >
                          <td class="p-1.5 border-r text-center text-gray-500">{{ i + 1 }}</td>
                          <td class="p-1.5 border-r">
                            <div class="font-semibold" :class="row.approval_status === 'REJECTED' ? 'line-through text-gray-500' : 'text-gray-800'">
                              {{ row.evaluator_nama }}
                            </div>
                            <div class="text-[11px] text-gray-500">{{ row.evaluator_divisi || '-' }}</div>
                          </td>
                          <td class="p-1.5 border-r text-center">
                            <span class="px-2 py-0.5 text-[11px] rounded-full font-bold bg-blue-100 text-blue-700 border border-blue-300">
                              {{ row.relationship_type }}
                            </span>
                          </td>
                          <td class="p-1.5 border-r text-center">
                            <span
                              class="px-2 py-0.5 text-[11px] rounded font-semibold"
                              :class="String(row.source || '').startsWith('Survey') ? 'bg-emerald-100 text-emerald-700 border border-emerald-300' : 'bg-gray-100 text-gray-600 border border-gray-300'"
                            >
                              {{ row.source || 'Manual / Sistem' }}
                            </span>
                          </td>
                          <td class="p-1.5 border-r text-center">
                            <span
                              v-if="row.approval_status === 'APPROVED'"
                              class="px-2 py-0.5 text-[11px] rounded-full border font-bold bg-emerald-100 text-emerald-700 border-emerald-300"
                            >
                              ACC
                            </span>
                            <span
                              v-else-if="row.approval_status === 'REJECTED'"
                              class="px-2 py-0.5 text-[11px] rounded-full border font-bold bg-red-100 text-red-700 border-red-300"
                            >
                              Tolak
                            </span>
                            <span
                              v-else
                              class="px-2 py-0.5 text-[11px] rounded-full border font-bold bg-amber-100 text-amber-700 border-amber-300"
                            >
                              Pending
                            </span>
                          </td>
                          <td v-if="actionText !== 'Read'" class="p-1.5 text-center">
                            <div class="inline-flex items-center gap-1">
                              <button
                                type="button"
                                @click="setRowApproval(row, 'APPROVED')"
                                :class="row.approval_status === 'APPROVED'
                                  ? 'bg-emerald-600 text-white'
                                  : 'border border-emerald-600 text-emerald-600 bg-white hover:bg-emerald-600 hover:text-white'"
                                class="text-xs cursor-pointer duration-150"
                                style="width: 26px; height: 24px; border-radius: 5px;"
                                title="ACC"
                              >
                                <Icon fa="check" />
                              </button>
                              <button
                                type="button"
                                @click="setRowApproval(row, 'REJECTED')"
                                :class="row.approval_status === 'REJECTED'
                                  ? 'bg-red-600 text-white'
                                  : 'border border-red-500 text-red-600 bg-white hover:bg-red-600 hover:text-white'"
                                class="text-xs cursor-pointer duration-150"
                                style="width: 26px; height: 24px; border-radius: 5px;"
                                title="Tolak"
                              >
                                <Icon fa="times" />
                              </button>
                            </div>
                          </td>
                        </tr>
                      </tbody>
                    </table>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
 
  <!-- Tombol Aksi Bawah -->
  <div v-if="actionText !== 'Read'" class="flex flex-wrap flex-row items-center justify-end gap-2 p-4 bg-white border-t rounded-b-md shadow-inner">
    <button
      type="button"
      class="bg-red-600 text-white font-semibold hover:bg-red-500 transition-transform duration-300 transform hover:-translate-y-0.5 rounded-md px-4 py-2 flex items-center gap-1 cursor-pointer"
      @click="onBack"
    >
      <Icon fa="times" /> Batal
    </button>
    <button
      type="button"
      class="bg-gray-700 text-white font-semibold hover:bg-gray-600 transition-transform duration-300 transform hover:-translate-y-0.5 rounded-md px-4 py-2 flex items-center gap-1 cursor-pointer"
      @click="onSave('DRAFT')"
    >
      <Icon fa="save" /> Simpan Draft
    </button>
    <button
      v-if="values.status !== 'POSTED'"
      type="button"
      class="bg-blue-600 text-white font-semibold hover:bg-blue-500 transition-transform duration-300 transform hover:-translate-y-0.5 rounded-md px-4 py-2 flex items-center gap-1 cursor-pointer"
      @click="onSave('SURVEY')"
    >
      <Icon fa="poll" /> Simpan &amp; Buka Survey
    </button>
    <button
      type="button"
      class="bg-green-600 text-white font-semibold hover:bg-green-500 transition-transform duration-300 transform hover:-translate-y-0.5 rounded-md px-4 py-2 flex items-center gap-1 cursor-pointer"
      @click="onSave('POSTED')"
    >
      <Icon fa="paper-plane" /> Simpan &amp; POSTED
    </button>
  </div>
 
  <!-- Modal Tambah Penilai Manual untuk Karyawan Yang Dinilai -->
  <div
    v-if="showAddModal"
    style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background-color: rgba(15, 23, 42, 0.55); z-index: 40; display: flex; align-items: center; justify-content: center; padding: 16px;"
    @click.self="showAddModal = false"
  >
    <div
      class="bg-white border border-gray-200"
      style="width: 100%; max-width: 520px; padding: 24px; border-radius: 12px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.25);"
    >
      <div class="flex justify-between items-center border-b" style="padding-bottom: 12px; margin-bottom: 18px;">
        <h3 class="text-base font-bold text-gray-800">
          Tambah Penilai untuk <span class="text-blue-600">{{ currentEvaluatee.nama }}</span>
        </h3>
        <button
          type="button"
          @click="showAddModal = false"
          class="text-gray-400 hover:text-gray-700 font-bold text-lg cursor-pointer"
          style="padding: 2px 6px;"
        >
          &times;
        </button>
      </div>

      <div>
        <div style="margin-bottom: 16px;">
          <FieldPopup
            class="w-full"
            :bind="{}"
            :value="formEvaluator.evaluator_id"
            @input="v => formEvaluator.evaluator_id = v"
            @update:valueFull="onModalEvaluatorSelected"
            valueField="id"
            displayField="nama_lengkap"
            label="Nama Karyawan Penilai"
            placeholder="Pilih karyawan..."
            :api="apiKaryAll"
            :check="false"
            :columns="[
              { headerName: 'No', valueGetter: (p) => p.node.rowIndex + 1, width: 50 },
              { field: 'kode', headerName: 'Kode', width: 90 },
              { field: 'nama_lengkap', headerName: 'Nama Karyawan', flex: 1 },
              { field: 'm_posisi.name', headerName: 'Posisi', flex: 1 },
              { field: 'm_divisi.name_old', headerName: 'Divisi', flex: 1 }
            ]"
          />
        </div>

        <div style="margin-bottom: 20px;">
          <label class="block text-xs font-semibold text-gray-700" style="margin-bottom: 6px;">
            Hubungan <span class="text-gray-400 font-normal">(Otomatis)</span>
          </label>
          <div
            class="border border-gray-200 bg-gray-50 text-xs font-semibold text-blue-700"
            style="padding: 8px 12px; border-radius: 6px;"
          >
            <span v-if="formEvaluator.evaluator_id">
              {{ formEvaluator.relationship_type }}
              <span class="text-gray-500 font-normal">
                ({{
                  formEvaluator.relationship_type === 'SELF' ? 'Diri Sendiri' :
                  formEvaluator.relationship_type === 'SUBORDINATE' ? 'Atasan Menilai Bawahan' :
                  formEvaluator.relationship_type === 'MANAGER' ? 'Bawahan Menilai Atasan' :
                  formEvaluator.relationship_type === 'PEER' ? 'Rekan Sedivisi' :
                  'Lintas Divisi'
                }})
              </span>
            </span>
            <span v-else class="text-gray-400 font-normal italic">
              Otomatis muncul setelah memilih penilai...
            </span>
          </div>
        </div>
      </div>

      <div class="flex justify-end items-center gap-2 border-t" style="padding-top: 14px;">
        <button
          type="button"
          @click="showAddModal = false"
          class="bg-gray-500 text-white hover:bg-gray-600 text-xs font-semibold cursor-pointer"
          style="padding: 7px 16px; border-radius: 6px;"
        >
          Batal
        </button>
        <button
          type="button"
          @click="onSaveEvaluatorToTempList"
          class="bg-blue-600 text-white hover:bg-blue-700 text-xs font-semibold cursor-pointer"
          style="padding: 7px 16px; border-radius: 6px;"
        >
          Tambahkan
        </button>
      </div>
    </div>
  </div>
 
</div>
@endverbatim
@endif