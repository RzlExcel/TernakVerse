<script setup lang="ts">
import { computed, inject, onBeforeUnmount, ref, watch, type ComputedRef, type Ref } from 'vue';
import { AlertCircle, CheckCircle2, Info, Loader2, Lock, MapPin } from 'lucide-vue-next';
import type { AdminFormData } from '../../../composables/ternakverse/admin/useAdminPortal';
import { KECAMATAN_LIST } from '../../../data/banyumasData';
import { usePermissions } from '../../../composables/ternakverse/usePermissions';

interface DesaOption {
    id: number;
    kode_desa: string;
    nama_desa: string;
    jenis: string;
}

interface KecamatanMeta {
    id: number;
    kode_kecamatan: string;
    nama_kecamatan: string;
    luas_hmt_ha: number;
}

interface DesaExistingSurvey {
    selected_desa: DesaOption;
    tahun: number;
    triwulan: number;
    has_record: boolean;
    has_population_record?: boolean | null;
    has_disease_record?: boolean | null;
    sapi_potong?: number;
    sapi_perah?: number;
    kambing?: number;
    kambing_perah?: number;
    domba?: number;
    ayam_broiler?: number;
    ayam_petelur?: number;
    pmk?: number;
    lsd?: number;
    zona?: string;
}

interface DesaEndpointResponse {
    status?: string;
    message?: string;
    data?: {
        kecamatan: KecamatanMeta;
        desa_list: DesaOption[];
        selected_desa: DesaOption | null;
        existing: DesaExistingSurvey | null;
    };
}

interface EditBaselineSnapshot {
    sapi_potong: number;
    sapi_perah: number;
    kambing: number;
    kambing_perah: number;
    domba: number;
    ayam_broiler: number;
    ayam_petelur: number;
    luas_hmt_ha: number;
    pmk: number;
    lsd: number;
    zona: AdminFormData['zona'];
}

const { can, canAny } = usePermissions();

const props = defineProps<{
    isEditing: boolean;
    formData: AdminFormData;
}>();

const POPULATION_FIELDS = [
    'sapi_potong',
    'sapi_perah',
    'kambing',
    'kambing_perah',
    'domba',
    'ayam_broiler',
    'ayam_petelur',
] as const;
type PopulationFieldKey = (typeof POPULATION_FIELDS)[number];
type PopulationSnapshot = Record<PopulationFieldKey, number>;

const desaBaselineSnapshot = ref<PopulationSnapshot | null>(null);

function captureDesaBaselineSnapshot(): PopulationSnapshot {
    return {
        sapi_potong: Number(props.formData.sapi_potong ?? 0),
        sapi_perah: Number(props.formData.sapi_perah ?? 0),
        kambing: Number(props.formData.kambing ?? 0),
        kambing_perah: Number(props.formData.kambing_perah ?? 0),
        domba: Number(props.formData.domba ?? 0),
        ayam_broiler: Number(props.formData.ayam_broiler ?? 0),
        ayam_petelur: Number(props.formData.ayam_petelur ?? 0),
    };
}

function markPopulationField(field: PopulationFieldKey): void {
    const fields = props.formData.populationFields ?? [];
    if (!fields.includes(field)) props.formData.populationFields = [...fields, field];
}

function syncChangedPopulationFieldsFromBaseline(): void {
    if (!isPerDesaSelected.value || !desaBaselineSnapshot.value) return;
    const baseline = desaBaselineSnapshot.value;
    for (const field of POPULATION_FIELDS) {
        const current = props.formData[field];
        if (typeof current === 'number' && Number.isFinite(current) && current !== baseline[field]) {
            markPopulationField(field);
        }
    }
}

watch(() => [props.formData.desa_id, props.formData.tahun, props.formData.triwulan], () => {
    props.formData.populationFields = [];
    desaBaselineSnapshot.value = null;
});

const sortedKecamatanOptions = computed(() =>
    [...KECAMATAN_LIST].sort((a, b) => a.nama.localeCompare(b.nama, 'id'))
);

const injectedAvailableYears = inject<Ref<number[]> | ComputedRef<number[]> | null>('adminAvailableYears', null);
const currentYear = new Date().getFullYear();
const yearOptions = computed<number[]>(() => {
    const raw = injectedAvailableYears?.value;
    const base = Array.isArray(raw) && raw.length > 0
        ? raw.map((y) => Number(y))
        : [currentYear - 2, currentYear - 1, currentYear];
    const set = new Set<number>([...base, currentYear, currentYear + 1]);
    if (typeof props.formData.tahun === 'number' && Number.isInteger(props.formData.tahun)) {
        set.add(props.formData.tahun);
    }
    return Array.from(set)
        .filter((y) => Number.isInteger(y) && y >= 2000 && y <= 2100)
        .sort((a, b) => a - b);
});

const desaList = ref<DesaOption[]>([]);
const isLoadingDesaList = ref(false);
const desaListError = ref<string | null>(null);
const isPrefillingDesa = ref(false);
const desaPrefillError = ref<string | null>(null);
const prefillStatus = ref<{ hasRecord: boolean; message: string } | null>(null);
const kecamatanHmtFromDb = ref<number | null>(null);
const editBaselineSnapshot = ref<EditBaselineSnapshot | null>(null);

let desaListAbortController: AbortController | null = null;
let desaListSeq = 0;
let desaPrefillAbortController: AbortController | null = null;
let desaPrefillSeq = 0;

function formatDesaLabel(desa: Pick<DesaOption, 'nama_desa' | 'jenis'>): string {
    const cleanName = desa.nama_desa.trim();
    if (!cleanName) return '';
    if (/^(desa|kelurahan|kel\.?)\s+/i.test(cleanName)) {
        return cleanName;
    }
    const prefix = desa.jenis.trim().toLowerCase() === 'kelurahan' ? 'Kel.' : 'Desa';
    return `${prefix} ${cleanName}`;
}

function normalizeZona(raw: unknown): AdminFormData['zona'] {
    const normalized = typeof raw === 'string' ? raw.trim().toLowerCase() : '';
    if (normalized === 'bahaya' || normalized === 'waspada' || normalized === 'aman') {
        return normalized;
    }
    return 'aman';
}

function abortDesaListFetch(): void {
    desaListSeq += 1;
    if (desaListAbortController) {
        desaListAbortController.abort();
        desaListAbortController = null;
    }
}

function abortDesaPrefillFetch(): void {
    desaPrefillSeq += 1;
    if (desaPrefillAbortController) {
        desaPrefillAbortController.abort();
        desaPrefillAbortController = null;
    }
}

function captureEditBaselineSnapshot(): void {
    editBaselineSnapshot.value = {
        sapi_potong: Number(props.formData.sapi_potong ?? 0),
        sapi_perah: Number(props.formData.sapi_perah ?? 0),
        kambing: Number(props.formData.kambing ?? 0),
        kambing_perah: Number(props.formData.kambing_perah ?? 0),
        domba: Number(props.formData.domba ?? 0),
        ayam_broiler: Number(props.formData.ayam_broiler ?? 0),
        ayam_petelur: Number(props.formData.ayam_petelur ?? 0),
        luas_hmt_ha: Number(props.formData.luas_hmt_ha ?? 0),
        pmk: Number(props.formData.pmk ?? 0),
        lsd: Number(props.formData.lsd ?? 0),
        zona: normalizeZona(props.formData.zona),
    };
}

function applySurveySnapshot(snap: EditBaselineSnapshot): void {
    props.formData.sapi_potong = snap.sapi_potong;
    props.formData.sapi_perah = snap.sapi_perah;
    props.formData.kambing = snap.kambing;
    props.formData.kambing_perah = snap.kambing_perah;
    props.formData.domba = snap.domba;
    props.formData.ayam_broiler = snap.ayam_broiler;
    props.formData.ayam_petelur = snap.ayam_petelur;
    props.formData.luas_hmt_ha = snap.luas_hmt_ha;
    props.formData.pmk = snap.pmk;
    props.formData.lsd = snap.lsd;
    props.formData.zona = snap.zona;
}

function resetCreateNumericFields(): void {
    applySurveySnapshot({
        sapi_potong: 0,
        sapi_perah: 0,
        kambing: 0,
        kambing_perah: 0,
        domba: 0,
        ayam_broiler: 0,
        ayam_petelur: 0,
        luas_hmt_ha: kecamatanHmtFromDb.value ?? 0,
        pmk: 0,
        lsd: 0,
        zona: 'aman',
    });
}

const isPerDesaSelected = computed(
    () =>
        typeof props.formData.desa_id === 'number' &&
        Number.isInteger(props.formData.desa_id) &&
        props.formData.desa_id > 0
);

const selectedDesaOption = computed<DesaOption | null>(() => {
    if (!isPerDesaSelected.value) return null;
    return desaList.value.find((d) => d.id === props.formData.desa_id) ?? null;
});

const selectedDesaLabel = computed(() => {
    if (selectedDesaOption.value) {
        return formatDesaLabel(selectedDesaOption.value);
    }
    if (props.formData.desa_nama?.trim()) {
        return formatDesaLabel({ nama_desa: props.formData.desa_nama, jenis: 'Desa' });
    }
    return '';
});

const selectedDesaValue = computed(() => (isPerDesaSelected.value ? String(props.formData.desa_id) : ''));

async function fetchDesaList(kodeKec: string, nama: string): Promise<void> {
    abortDesaListFetch();
    abortDesaPrefillFetch();
    const seq = ++desaListSeq;
    isPrefillingDesa.value = false;
    desaPrefillError.value = null;
    if (!isPerDesaSelected.value) {
        props.formData.desa_has_population_record = null;
        props.formData.desa_has_disease_record = null;
    }

    const trimmedKode = kodeKec.trim();
    const trimmedNama = nama.trim();
    if (!trimmedKode && !trimmedNama) {
        desaList.value = [];
        desaListError.value = null;
        isLoadingDesaList.value = false;
        prefillStatus.value = null;
        kecamatanHmtFromDb.value = null;
        return;
    }

    const controller = new AbortController();
    desaListAbortController = controller;
    isLoadingDesaList.value = true;
    desaListError.value = null;

    const params = new URLSearchParams();
    if (trimmedKode) params.set('kode_kec', trimmedKode);
    if (trimmedNama) params.set('nama', trimmedNama);

    try {
        const response = await fetch(`/admin/api/survey-quarterly/desa?${params.toString()}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            signal: controller.signal,
        });

        const payload = (await response.json().catch(() => null)) as DesaEndpointResponse | null;
        if (seq !== desaListSeq) return;

        if (!response.ok || payload?.status !== 'success' || !payload.data) {
            desaList.value = [];
            kecamatanHmtFromDb.value = null;
            desaListError.value = payload?.message || 'Gagal memuat daftar desa/kelurahan dari server.';
            return;
        }

        desaList.value = Array.isArray(payload.data.desa_list) ? payload.data.desa_list : [];
        kecamatanHmtFromDb.value = Number(payload.data.kecamatan?.luas_hmt_ha ?? 0);
    } catch (error) {
        if ((error as DOMException)?.name === 'AbortError') return;
        if (seq !== desaListSeq) return;
        desaList.value = [];
        kecamatanHmtFromDb.value = null;
        desaListError.value = 'Gagal terhubung ke server saat memuat daftar desa/kelurahan.';
    } finally {
        if (seq === desaListSeq) {
            isLoadingDesaList.value = false;
            if (desaListAbortController === controller) {
                desaListAbortController = null;
            }
        }
    }
}

async function fetchDesaPrefill(desaId: number): Promise<void> {
    abortDesaPrefillFetch();
    const seq = ++desaPrefillSeq;
    props.formData.desa_has_population_record = null;
    props.formData.desa_has_disease_record = null;

    const trimmedKode = props.formData.kode_kec?.trim() ?? '';
    const trimmedNama = props.formData.nama?.trim() ?? '';
    if (!trimmedKode && !trimmedNama) {
        isPrefillingDesa.value = false;
        return;
    }

    const tahun = Number(props.formData.tahun || new Date().getFullYear());
    const triwulan = Number(props.formData.triwulan || 1);

    const controller = new AbortController();
    desaPrefillAbortController = controller;
    isPrefillingDesa.value = true;
    desaPrefillError.value = null;
    prefillStatus.value = null;

    const params = new URLSearchParams();
    if (trimmedKode) params.set('kode_kec', trimmedKode);
    if (trimmedNama) params.set('nama', trimmedNama);
    params.set('desa_id', String(desaId));
    params.set('tahun', String(tahun));
    params.set('triwulan', String(triwulan));

    try {
        const response = await fetch(`/admin/api/survey-quarterly/desa?${params.toString()}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            signal: controller.signal,
        });

        const payload = (await response.json().catch(() => null)) as DesaEndpointResponse | null;
        if (seq !== desaPrefillSeq || props.formData.desa_id !== desaId) return;

        if (!response.ok || payload?.status !== 'success' || !payload.data?.existing) {
            desaPrefillError.value = payload?.message || 'Gagal memuat data tersimpan untuk desa terpilih.';
            return;
        }

        const existing = payload.data.existing;
        props.formData.desa_has_population_record =
            typeof existing.has_population_record === 'boolean' ? existing.has_population_record : null;
        props.formData.desa_has_disease_record =
            typeof existing.has_disease_record === 'boolean' ? existing.has_disease_record : null;
        const kecHmt = Number(payload.data.kecamatan?.luas_hmt_ha ?? 0);
        kecamatanHmtFromDb.value = kecHmt;
        props.formData.luas_hmt_ha = kecHmt;

        if (typeof existing.sapi_potong === 'number') props.formData.sapi_potong = existing.sapi_potong;
        if (typeof existing.sapi_perah === 'number') props.formData.sapi_perah = existing.sapi_perah;
        if (typeof existing.kambing === 'number') props.formData.kambing = existing.kambing;
        if (typeof existing.kambing_perah === 'number') props.formData.kambing_perah = existing.kambing_perah;
        if (typeof existing.domba === 'number') props.formData.domba = existing.domba;
        if (typeof existing.ayam_broiler === 'number') props.formData.ayam_broiler = existing.ayam_broiler;
        if (typeof existing.ayam_petelur === 'number') props.formData.ayam_petelur = existing.ayam_petelur;

        if (typeof existing.pmk === 'number') props.formData.pmk = existing.pmk;
        if (typeof existing.lsd === 'number') props.formData.lsd = existing.lsd;
        if (typeof existing.zona === 'string') props.formData.zona = normalizeZona(existing.zona);

        props.formData.populationFields = [];
        desaBaselineSnapshot.value = captureDesaBaselineSnapshot();

        const labelDesa = formatDesaLabel(existing.selected_desa);
        props.formData.desa_nama = existing.selected_desa.nama_desa;
        prefillStatus.value = existing.has_record
            ? {
                  hasRecord: true,
                  message: `Data tersimpan dimuat untuk ${labelDesa} (Tahun ${existing.tahun} TW ${existing.triwulan})`,
              }
            : {
                  hasRecord: false,
                  message: `Belum ada catatan untuk ${labelDesa} pada Tahun ${existing.tahun} TW ${existing.triwulan} (nilai awal 0)`,
              };
    } catch (error) {
        if ((error as DOMException)?.name === 'AbortError') return;
        if (seq !== desaPrefillSeq) return;
        desaPrefillError.value = 'Gagal terhubung ke server saat memuat data desa terpilih.';
    } finally {
        if (seq === desaPrefillSeq) {
            isPrefillingDesa.value = false;
            if (desaPrefillAbortController === controller) {
                desaPrefillAbortController = null;
            }
        }
    }
}

function handleKecamatanSelect(event: Event): void {
    const selectedNama = (event.target as HTMLSelectElement).value;
    const wasPerDesaSelected = isPerDesaSelected.value;

    abortDesaPrefillFetch();
    isPrefillingDesa.value = false;
    props.formData.nama = selectedNama;
    const matched = KECAMATAN_LIST.find((k) => k.nama === selectedNama);
    props.formData.kode_kec = matched ? matched.kode_kec : '';
    props.formData.desa_id = null;
    props.formData.desa_nama = '';
    props.formData.desa_has_population_record = null;
    props.formData.desa_has_disease_record = null;
    props.formData.populationFields = [];
    desaBaselineSnapshot.value = null;
    desaList.value = [];
    desaListError.value = null;
    desaPrefillError.value = null;
    prefillStatus.value = null;
    kecamatanHmtFromDb.value = null;

    if (wasPerDesaSelected) {
        resetCreateNumericFields();
    }
}

function handleDesaSelect(event: Event): void {
    const rawValue = (event.target as HTMLSelectElement).value;

    if (!rawValue) {
        abortDesaPrefillFetch();
        isPrefillingDesa.value = false;
        props.formData.desa_id = null;
        props.formData.desa_nama = '';
        props.formData.desa_has_population_record = null;
        props.formData.desa_has_disease_record = null;
        props.formData.populationFields = [];
        desaBaselineSnapshot.value = null;
        prefillStatus.value = null;
        desaPrefillError.value = null;

        if (props.isEditing && editBaselineSnapshot.value) {
            applySurveySnapshot(editBaselineSnapshot.value);
        } else {
            resetCreateNumericFields();
        }
        return;
    }

    const parsedId = Number(rawValue);
    if (!Number.isInteger(parsedId) || parsedId <= 0) return;

    const matchedDesa = desaList.value.find((d) => d.id === parsedId);
    props.formData.desa_id = parsedId;
    props.formData.desa_nama = matchedDesa?.nama_desa ?? '';
    props.formData.desa_has_population_record = null;
    props.formData.desa_has_disease_record = null;
    void fetchDesaPrefill(parsedId);
}

const canEditPopulation = computed(() => {
    if (isPerDesaSelected.value && typeof props.formData.desa_has_population_record === 'boolean') {
        return props.formData.desa_has_population_record ? can('population.update') : can('population.create');
    }
    return props.isEditing ? can('population.update') : can('population.create');
});
const canEditDisease = computed(() => {
    if (isPerDesaSelected.value && typeof props.formData.desa_has_disease_record === 'boolean') {
        return props.formData.desa_has_disease_record ? can('disease.update') : can('disease.create');
    }
    return props.isEditing ? can('disease.update') : can('disease.create');
});
const canEditHmt = computed(() => !isPerDesaSelected.value && (can('population.update') || can('webgis.manage_layers')));
const canCreateNew = computed(() => canAny(['population.create', 'disease.create']));
const canSubmitForm = computed(
    () =>
        ((canEditPopulation.value && isPerDesaSelected.value) ||
            canEditDisease.value ||
            canEditHmt.value) &&
        !isPrefillingDesa.value &&
        !(isPerDesaSelected.value && Boolean(desaPrefillError.value))
);

const emit = defineEmits<{
    (e: 'save', createAnother: boolean): void;
    (e: 'cancel'): void;
}>();

function handleSubmit(createAnother: boolean): void {
    if (!canSubmitForm.value) return;
    syncChangedPopulationFieldsFromBaseline();
    emit('save', createAnother);
}

watch(
    () => props.formData,
    (newData) => {
        if (!newData) return;

        // Normalize legacy kategori_utama values
        if (newData.kategori_utama === 'Kambing / Domba') {
            newData.kategori_utama = 'Kambing Potong';
        } else if (newData.kategori_utama === 'Ayam Broiler') {
            newData.kategori_utama = 'Ayam Potong / Broiler';
        }
    },
    { immediate: true, deep: true }
);

watch(
    () => [props.isEditing, props.formData.kode_kec, props.formData.nama] as const,
    ([isEditing, kodeKec, nama]) => {
        if (isEditing && (kodeKec || nama)) {
            if (!isPerDesaSelected.value) {
                captureEditBaselineSnapshot();
            }
        } else {
            editBaselineSnapshot.value = null;
        }

        void fetchDesaList(kodeKec ?? '', nama ?? '');
    },
    { immediate: true }
);

watch(
    () => [props.formData.tahun, props.formData.triwulan] as const,
    ([newTahun, newTriwulan], [oldTahun, oldTriwulan]) => {
        if (!isPerDesaSelected.value) return;
        if (newTahun === oldTahun && newTriwulan === oldTriwulan) return;
        void fetchDesaPrefill(props.formData.desa_id as number);
    }
);

onBeforeUnmount(() => {
    abortDesaListFetch();
    abortDesaPrefillFetch();
});
</script>

<template>
    <div class="w-full space-y-4">
        <!-- Breadcrumbs -->
        <div class="text-xs font-semibold text-[#6E776D] dark:text-[#858585]">
            Data Peternakan &gt; {{ props.isEditing ? 'Edit Data Wilayah' : 'Input Data Baru' }}
        </div>

        <!-- Header -->
        <div>
            <h1 class="font-display font-extrabold text-2xl md:text-3xl tracking-tight text-[#171B17] dark:text-[#F5F5F5]">
                {{ props.isEditing ? 'Edit Data Peternakan Wilayah' : 'Input Data Peternakan Baru' }}
            </h1>
            <p class="text-xs text-[#6E776D] dark:text-[#B3B3B3] mt-0.5">
                Formulir pencatatan dan verifikasi berkala populasi komoditas, produksi, serta kasus penyakit hewan
            </p>
        </div>

        <!-- FORM GRID FULL WIDTH -->
        <div class="w-full bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-xl p-6 md:p-8 space-y-6 shadow-sm">
            <!-- Row 1: 2 Kolom Seimbang (Nama Wilayah & Kode Kemendagri) -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 w-full">
                <div class="w-full">
                    <label class="block text-xs font-semibold text-[#171B17] dark:text-[#F5F5F5] mb-2">
                        Nama Wilayah / Kecamatan<span class="text-rose-500 dark:text-rose-400">*</span>
                    </label>
                    <input
                        v-if="props.isEditing"
                        :value="props.formData.nama"
                        type="text"
                        readonly
                        disabled
                        class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3.5 text-sm text-[#171B17] dark:text-[#F5F5F5] outline-none opacity-75 cursor-not-allowed"
                    />
                    <select
                        v-else
                        :value="props.formData.nama"
                        @change="handleKecamatanSelect"
                        class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3.5 text-sm text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] focus:ring-1 focus:ring-[#00D084]/30 transition-colors cursor-pointer"
                    >
                        <option value="" disabled class="bg-white dark:bg-[#181818] text-[#858585]">
                            Pilih 1 dari 27 Kecamatan Kabupaten Banyumas
                        </option>
                        <option
                            v-for="kec in sortedKecamatanOptions"
                            :key="kec.kode_kec"
                            :value="kec.nama"
                            class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]"
                        >
                            {{ kec.nama }} ({{ kec.kode_kec }})
                        </option>
                    </select>
                </div>

                <div class="w-full">
                    <label class="block text-xs font-semibold text-[#171B17] dark:text-[#F5F5F5] mb-2">
                        Kode Kemendagri Wilayah<span class="text-rose-500 dark:text-rose-400">*</span>
                    </label>
                    <input
                        :value="props.formData.kode_kec"
                        type="text"
                        readonly
                        disabled
                        placeholder="Terisi otomatis dari 27 kecamatan Banyumas"
                        class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3.5 text-sm text-[#171B17] dark:text-[#F5F5F5] placeholder:text-[#858585] outline-none opacity-75 cursor-not-allowed font-mono tabular-nums"
                    />
                </div>
            </div>

            <!-- Row 1b: Desa / Kelurahan Spesifik (Opsional - Create & Edit) -->
            <div class="w-full space-y-2">
                <label
                    for="admin-desa-select"
                    class="flex items-center gap-1.5 text-xs font-semibold text-[#171B17] dark:text-[#F5F5F5]"
                >
                    <MapPin class="w-3.5 h-3.5 text-[#00D084] flex-shrink-0" />
                    <span>Desa / Kelurahan (Opsional — Spesifik Desa)</span>
                </label>
                <select
                    id="admin-desa-select"
                    :value="selectedDesaValue"
                    :disabled="!props.formData.nama || isLoadingDesaList"
                    @change="handleDesaSelect"
                    class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3.5 text-sm text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] focus:ring-1 focus:ring-[#00D084]/30 transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                >
                    <option value="" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">
                        Tingkat kecamatan (HMT dan kasus). Pilih desa untuk populasi.
                    </option>
                    <option
                        v-for="desa in desaList"
                        :key="desa.id"
                        :value="String(desa.id)"
                        class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]"
                    >
                        {{ formatDesaLabel(desa) }}
                    </option>
                </select>

                <div
                    v-if="isLoadingDesaList"
                    class="flex items-center gap-1.5 text-[11px] font-medium text-[#6E776D] dark:text-[#B3B3B3]"
                >
                    <Loader2 class="w-3.5 h-3.5 animate-spin text-[#00D084] flex-shrink-0" />
                    <span>Memuat daftar desa...</span>
                </div>
                <div
                    v-else-if="isPrefillingDesa"
                    class="flex items-center gap-1.5 text-[11px] font-medium text-[#6E776D] dark:text-[#B3B3B3]"
                >
                    <Loader2 class="w-3.5 h-3.5 animate-spin text-[#00D084] flex-shrink-0" />
                    <span>Memuat data tersimpan untuk desa terpilih...</span>
                </div>
                <div
                    v-if="desaListError || desaPrefillError"
                    role="alert"
                    class="flex items-center gap-1.5 text-[11px] font-medium text-rose-700 dark:text-rose-300 bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-500/30 rounded-lg px-3 py-2"
                >
                    <AlertCircle class="w-3.5 h-3.5 flex-shrink-0" />
                    <span>{{ desaListError || desaPrefillError }}</span>
                </div>
                <div
                    v-else-if="prefillStatus && !isLoadingDesaList && !isPrefillingDesa"
                    :class="
                        prefillStatus.hasRecord
                            ? 'text-emerald-800 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-500/30'
                            : 'text-[#444C43] dark:text-[#C7CEC6] bg-[#F4F5F2] dark:bg-[#181818] border-[#E0E4DD] dark:border-[#2A2A2A]'
                    "
                    class="flex items-center gap-1.5 text-[11px] font-medium border rounded-lg px-3 py-2"
                >
                    <CheckCircle2 v-if="prefillStatus.hasRecord" class="w-3.5 h-3.5 flex-shrink-0 text-emerald-600 dark:text-emerald-400" />
                    <Info v-else class="w-3.5 h-3.5 flex-shrink-0 text-[#6E776D] dark:text-[#B3B3B3]" />
                    <span>{{ prefillStatus.message }}</span>
                </div>
                <p
                    v-else-if="!props.formData.nama"
                    class="text-[11px] text-[#6E776D] dark:text-[#858585]"
                >
                    Pilih kecamatan terlebih dahulu untuk menampilkan daftar desa/kelurahan.
                </p>
            </div>

            <!-- Periode Data Pencatatan (Tahun & Triwulan) -->
            <div class="border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg p-4 bg-[#F8F9F6] dark:bg-[#151515] space-y-3">
                <div class="flex items-center gap-2">
                    <span class="inline-block w-2 h-2 rounded-full bg-[#00D084]"></span>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-[#171B17] dark:text-[#F5F5F5]">
                        Periode Data Pencatatan (Tahun &amp; Triwulan)
                    </h2>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 w-full">
                    <div>
                        <label class="block text-xs font-semibold text-[#171B17] dark:text-[#F5F5F5] mb-2">
                            Tahun Pencatatan<span class="text-rose-500 dark:text-rose-400">*</span>
                        </label>
                        <select
                            v-model.number="props.formData.tahun"
                            class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3.5 text-sm text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] cursor-pointer"
                        >
                            <option
                                v-for="yr in yearOptions"
                                :key="yr"
                                :value="yr"
                                class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]"
                            >
                                {{ yr === currentYear ? `${yr} (Tahun Berjalan)` : yr }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#171B17] dark:text-[#F5F5F5] mb-2">
                            Triwulan Pencatatan<span class="text-rose-500 dark:text-rose-400">*</span>
                        </label>
                        <select
                            v-model.number="props.formData.triwulan"
                            class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3.5 text-sm text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] cursor-pointer"
                        >
                            <option :value="1" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Triwulan I (Jan - Mar)</option>
                            <option :value="2" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Triwulan II (Apr - Jun)</option>
                            <option :value="3" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Triwulan III (Jul - Sep)</option>
                            <option :value="4" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Triwulan IV (Okt - Des)</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Row 2: 2 Kolom Seimbang (Angka Populasi/Produksi/Kasus di Kiri, Catatan di Kanan) -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 w-full">
                <!-- Left Column -->
                <div class="space-y-4 w-full">
                    <div>
                        <label class="block text-xs font-semibold text-[#171B17] dark:text-[#F5F5F5] mb-2">
                            Komoditas Unggulan
                        </label>
                        <select
                            v-model="props.formData.kategori_utama"
                            class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3.5 text-sm text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] cursor-pointer"
                        >
                            <option value="Sapi Potong" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Sapi Potong (Pedaging)</option>
                            <option value="Sapi Perah" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Sapi Perah (Penghasil Susu)</option>
                            <option value="Kambing Potong" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Kambing Potong (Pedaging)</option>
                            <option value="Kambing Perah" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Kambing Perah (Susu Kambing)</option>
                            <option value="Domba" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Domba (Pedaging &amp; Wol)</option>
                            <option value="Ayam Potong / Broiler" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Ayam Potong / Broiler (Pedaging)</option>
                            <option value="Ayam Petelur / Layer" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Ayam Petelur / Layer (Penghasil Telur)</option>
                        </select>
                    </div>

                    <!-- Grid Angka Populasi & Kasus -->
                    <div
                        v-if="!canEditPopulation"
                        class="flex items-center gap-1.5 text-[11px] font-medium text-[#6E776D] dark:text-[#858585] bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3 py-2"
                    >
                        <Lock class="w-3.5 h-3.5 flex-shrink-0" />
                        <span>Izin ubah data populasi ternak dinonaktifkan</span>
                    </div>

                    <div
                        v-else-if="!isPerDesaSelected"
                        class="flex items-center gap-1.5 text-[11px] font-medium text-[#444C43] dark:text-[#C7CEC6] bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#2A2A2A] rounded-lg px-3 py-2"
                    >
                        <Info class="w-3.5 h-3.5 flex-shrink-0 text-[#00D084]" />
                        <span>Pilih desa/kelurahan untuk mengubah data populasi ternak (termasuk mengisi 0). Tanpa desa, Anda tetap dapat menyimpan luas HMT atau kasus penyakit tingkat kecamatan.</span>
                    </div>

                    <div class="grid grid-cols-2 gap-3 w-full">
                        <div>
                            <label class="block text-[11px] font-semibold text-[#6E776D] dark:text-[#B3B3B3] mb-1">Populasi Sapi Potong</label>
                            <input
                                v-model.number="props.formData.sapi_potong"
                                @input="markPopulationField('sapi_potong')"
                                @change="markPopulationField('sapi_potong')"
                                min="0"
                                type="number"
                                :disabled="!canEditPopulation || !isPerDesaSelected || isPrefillingDesa"
                                class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3 text-sm text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] font-mono tabular-nums disabled:opacity-50 disabled:cursor-not-allowed"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#6E776D] dark:text-[#B3B3B3] mb-1">Populasi Sapi Perah</label>
                            <input
                                v-model.number="props.formData.sapi_perah"
                                @input="markPopulationField('sapi_perah')"
                                @change="markPopulationField('sapi_perah')"
                                min="0"
                                type="number"
                                :disabled="!canEditPopulation || !isPerDesaSelected || isPrefillingDesa"
                                class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3 text-sm text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] font-mono tabular-nums disabled:opacity-50 disabled:cursor-not-allowed"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#6E776D] dark:text-[#B3B3B3] mb-1">Populasi Kambing Potong</label>
                            <input
                                v-model.number="props.formData.kambing"
                                @input="markPopulationField('kambing')"
                                @change="markPopulationField('kambing')"
                                min="0"
                                type="number"
                                :disabled="!canEditPopulation || !isPerDesaSelected || isPrefillingDesa"
                                class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3 text-sm text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] font-mono tabular-nums disabled:opacity-50 disabled:cursor-not-allowed"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#6E776D] dark:text-[#B3B3B3] mb-1">Populasi Kambing Perah</label>
                            <input
                                v-model.number="props.formData.kambing_perah"
                                @input="markPopulationField('kambing_perah')"
                                @change="markPopulationField('kambing_perah')"
                                min="0"
                                type="number"
                                :disabled="!canEditPopulation || !isPerDesaSelected || isPrefillingDesa"
                                class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3 text-sm text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] font-mono tabular-nums disabled:opacity-50 disabled:cursor-not-allowed"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#6E776D] dark:text-[#B3B3B3] mb-1">Populasi Domba</label>
                            <input
                                v-model.number="props.formData.domba"
                                @input="markPopulationField('domba')"
                                @change="markPopulationField('domba')"
                                min="0"
                                type="number"
                                :disabled="!canEditPopulation || !isPerDesaSelected || isPrefillingDesa"
                                class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3 text-sm text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] font-mono tabular-nums disabled:opacity-50 disabled:cursor-not-allowed"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#6E776D] dark:text-[#B3B3B3] mb-1">Populasi Ayam Potong / Broiler</label>
                            <input
                                v-model.number="props.formData.ayam_broiler"
                                @input="markPopulationField('ayam_broiler')"
                                @change="markPopulationField('ayam_broiler')"
                                min="0"
                                type="number"
                                :disabled="!canEditPopulation || !isPerDesaSelected || isPrefillingDesa"
                                class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3 text-sm text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] font-mono tabular-nums disabled:opacity-50 disabled:cursor-not-allowed"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#6E776D] dark:text-[#B3B3B3] mb-1">Populasi Ayam Petelur / Layer</label>
                            <input
                                v-model.number="props.formData.ayam_petelur"
                                @input="markPopulationField('ayam_petelur')"
                                @change="markPopulationField('ayam_petelur')"
                                min="0"
                                type="number"
                                :disabled="!canEditPopulation || !isPerDesaSelected || isPrefillingDesa"
                                class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3 text-sm text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] font-mono tabular-nums disabled:opacity-50 disabled:cursor-not-allowed"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#6E776D] dark:text-[#B3B3B3] mb-1">Luas Lahan HMT (Hektar)</label>
                            <input
                                v-model.number="props.formData.luas_hmt_ha"
                                type="number"
                                :disabled="!canEditHmt"
                                class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3 text-sm text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] font-mono tabular-nums disabled:opacity-50 disabled:cursor-not-allowed"
                            />
                            <p
                                v-if="!canEditHmt"
                                class="mt-1 flex items-start gap-1 text-[11px] leading-snug text-[#6E776D] dark:text-[#858585]"
                            >
                                <Lock class="w-3 h-3 mt-0.5 flex-shrink-0" />
                                <span v-if="isPerDesaSelected">Luas HMT dikelola pada tingkat kecamatan (tidak diubah saat menyimpan data per desa).</span>
                                <span v-else>Perlu izin ubah populasi atau kelola layer WebGIS untuk mengubah luas HMT kecamatan.</span>
                            </p>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-rose-600 dark:text-rose-400 mb-1">Kasus Aktif PMK</label>
                            <input
                                v-model.number="props.formData.pmk"
                                type="number"
                                :disabled="!canEditDisease"
                                class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-rose-300 dark:border-rose-500/30 rounded-lg px-3 text-sm text-rose-600 dark:text-rose-400 font-bold outline-none focus:border-rose-500 font-mono tabular-nums disabled:opacity-50 disabled:cursor-not-allowed"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-amber-600 dark:text-amber-400 mb-1">Kasus Aktif LSD</label>
                            <input
                                v-model.number="props.formData.lsd"
                                type="number"
                                :disabled="!canEditDisease"
                                class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-amber-300 dark:border-amber-500/30 rounded-lg px-3 text-sm text-amber-600 dark:text-amber-400 font-bold outline-none focus:border-amber-500 font-mono tabular-nums disabled:opacity-50 disabled:cursor-not-allowed"
                            />
                        </div>
                    </div>

                    <div
                        v-if="!canEditDisease"
                        class="flex items-center gap-1.5 text-[11px] font-medium text-[#6E776D] dark:text-[#858585] bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3 py-2"
                    >
                        <Lock class="w-3.5 h-3.5 flex-shrink-0" />
                        <span>Izin kasus penyakit dinonaktifkan</span>
                    </div>

                    <div>
                        <label class="block text-[11px] font-semibold text-[#6E776D] dark:text-[#B3B3B3] mb-1">Status Zonasi EWS</label>
                        <select
                            v-model="props.formData.zona"
                            :disabled="!canEditDisease"
                            class="w-full h-10 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-3.5 text-sm text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            <option value="aman" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Zona Hijau (Aman / Bebas Wabah)</option>
                            <option value="waspada" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Zona Kuning (Waspada)</option>
                            <option value="bahaya" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Zona Merah (Tertular / Bahaya)</option>
                        </select>
                    </div>
                </div>

                <!-- Right Column: Catatan Verifikasi Lapangan -->
                <div class="flex flex-col w-full">
                    <label class="block text-xs font-semibold text-[#171B17] dark:text-[#F5F5F5] mb-1">
                        Catatan Verifikasi Lapangan
                        <span class="ml-1.5 text-[10px] font-normal text-[#6E776D] dark:text-[#858585]">(Opsional &middot; Catatan lokal sesi)</span>
                    </label>
                    <p class="text-[11px] text-[#6E776D] dark:text-[#858585] mb-2">
                        Catatan ini hanya untuk referensi sesi input dan tidak disimpan ke tabel survei triwulanan. Data produksi pangan dikelola terpisah pada tab Produksi Komoditas.
                    </p>
                    <textarea
                        v-model="props.formData.catatan"
                        rows="8"
                        placeholder="Catatan referensi sementara petugas lapangan (tidak dipersistensikan ke tabel survei)"
                        class="w-full flex-1 min-h-44 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg p-3.5 text-sm text-[#171B17] dark:text-[#F5F5F5] placeholder:text-[#858585] outline-none focus:border-[#00D084] focus:ring-1 focus:ring-[#00D084]/30 resize-y transition-colors"
                    ></textarea>
                </div>
            </div>

            <!-- TOMBOL AKSI -->
            <div class="space-y-3 pt-5 border-t border-[#E0E4DD] dark:border-[#1E1E1E] w-full">
                <div
                    v-if="isPerDesaSelected && selectedDesaLabel"
                    class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-emerald-800 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-500/30 rounded-lg px-3 py-1.5"
                >
                    <MapPin class="w-3.5 h-3.5 flex-shrink-0 text-emerald-600 dark:text-emerald-400" />
                    <span>Menyimpan data khusus {{ selectedDesaLabel }} ({{ props.formData.nama }})</span>
                </div>

                <div class="flex flex-wrap items-center gap-3 w-full">
                    <button
                        type="button"
                        :disabled="!canSubmitForm"
                        @click="handleSubmit(false)"
                        class="h-10 px-6 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        {{ isPrefillingDesa ? 'Memuat Data Desa...' : 'Simpan Perubahan' }}
                    </button>

                    <button
                        v-if="canCreateNew"
                        type="button"
                        :disabled="!canSubmitForm"
                        @click="handleSubmit(true)"
                        class="h-10 px-4 rounded-lg bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] hover:border-[#00D084] text-[#171B17] dark:text-[#F5F5F5] text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        Simpan &amp; Tambah Lagi
                    </button>

                    <button
                        type="button"
                        @click="emit('cancel')"
                        class="h-10 px-4 rounded-lg bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] text-[#444C43] dark:text-[#B3B3B3] hover:bg-[#EDEFEB] dark:hover:bg-[#282828] text-xs font-semibold transition-colors cursor-pointer"
                    >
                        Batal
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
