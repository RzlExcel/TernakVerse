<script setup lang="ts">
import { computed } from 'vue';
import { FileDown, FileText, Compass, Layers, Download, Lock } from 'lucide-vue-next';
import { KECAMATAN_LIST, type KecamatanData } from '../../../data/banyumasData';
import { usePermissions } from '../../../composables/ternakverse/usePermissions';

const { can } = usePermissions();

const props = withDefaults(defineProps<{
    kecamatanList?: KecamatanData[];
    selectedYear?: number | 'all';
}>(), {
    kecamatanList: () => [],
    selectedYear: 2026,
});

const emit = defineEmits<{
    (e: 'showToast', msg: string): void;
}>();

const resolvedExportYear = computed<number>(() => {
    return props.selectedYear && props.selectedYear !== 'all' ? props.selectedYear : 2026;
});

const dataKecamatan = computed<KecamatanData[]>(() => {
    return props.kecamatanList && props.kecamatanList.length > 0
        ? props.kecamatanList
        : KECAMATAN_LIST;
});

function triggerDownload(content: string, filename: string, mimeType: string): void {
    const blob = new Blob([content], { type: mimeType });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
}

// --------------------------------------------------------
// 1. GENERATOR EXCEL MULTI-SHEET (.XLSX LIVE DATABASE)
// --------------------------------------------------------
function downloadMultiSheetExcel(): void {
    if (!can('reports.export_excel')) return;
    const tahun = resolvedExportYear.value;
    emit('showToast', `Mengunduh Buku Kerja Excel Multi-Sheet (.xlsx) Tahun ${tahun}...`);
    window.location.href = `/internal/laporan/ekspor-excel?tahun=${tahun}`;
}

// --------------------------------------------------------
// 2. GENERATOR RINGKASAN EKSEKUTIF (PDF RESMI)
// --------------------------------------------------------
function downloadRingkasanEksekutif(): void {
    if (!can('reports.export_pdf')) return;
    const tahun = resolvedExportYear.value;
    emit('showToast', `Mengunduh Laporan Resmi Eksekutif PDF Tahun ${tahun}...`);
    window.location.href = `/internal/laporan/ekspor-pdf?tahun=${tahun}`;
}

// --------------------------------------------------------
// 3. GENERATOR METADATA GEOSPASIAL ISO 19115 (XML)
// --------------------------------------------------------
function downloadMetadataXml(): void {
    if (!can('reports.export_iso_xml')) return;
    const filename = `ID-DINPERTAN-BMS-TERNAKVERSE-${resolvedExportYear.value}.xml`;
    const content = `<?xml version="1.0" encoding="UTF-8"?>
<gmd:MD_Metadata xmlns:gmd="http://www.isotc211.org/2005/gmd"
                 xmlns:gco="http://www.isotc211.org/2005/gco"
                 xmlns:gml="http://www.opengis.net/gml/3.2"
                 xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                 xsi:schemaLocation="http://www.isotc211.org/2005/gmd http://schemas.opengis.net/iso/19139/20070417/gmd/gmd.xsd">
    <gmd:fileIdentifier>
        <gco:CharacterString>ID-DINPERTAN-BMS-TERNAKVERSE-2026</gco:CharacterString>
    </gmd:fileIdentifier>
    <gmd:language>
        <gco:CharacterString>ind</gco:CharacterString>
    </gmd:language>
    <gmd:characterSet>
        <gmd:MD_CharacterSetCode codeList="http://standards.iso.org/iso/19139/resources/gmxCodelists.xml#MD_CharacterSetCode" codeListValue="utf8">utf8</gmd:MD_CharacterSetCode>
    </gmd:characterSet>
    <gmd:hierarchyLevel>
        <gmd:MD_ScopeCode codeList="http://standards.iso.org/iso/19139/resources/gmxCodelists.xml#MD_ScopeCode" codeListValue="dataset">dataset</gmd:MD_ScopeCode>
    </gmd:hierarchyLevel>
    <gmd:contact>
        <gmd:CI_ResponsibleParty>
            <gmd:organisationName>
                <gco:CharacterString>Dinas Pertanian dan Ketahanan Pangan Kabupaten Banyumas</gco:CharacterString>
            </gmd:organisationName>
            <gmd:positionName>
                <gco:CharacterString>Administrator Data Spasial Peternakan</gco:CharacterString>
            </gmd:positionName>
            <gmd:contactInfo>
                <gmd:CI_Contact>
                    <gmd:address>
                        <gmd:CI_Address>
                            <gmd:deliveryPoint>
                                <gco:CharacterString>Jl. Prof. Dr. Suharso No. 45</gco:CharacterString>
                            </gmd:deliveryPoint>
                            <gmd:city>
                                <gco:CharacterString>Purwokerto</gco:CharacterString>
                            </gmd:city>
                            <gmd:administrativeArea>
                                <gco:CharacterString>Jawa Tengah</gco:CharacterString>
                            </gmd:administrativeArea>
                            <gmd:postalCode>
                                <gco:CharacterString>53114</gco:CharacterString>
                            </gmd:postalCode>
                            <gmd:electronicMailAddress>
                                <gco:CharacterString>dinpertan@banyumaskab.go.id</gco:CharacterString>
                            </gmd:electronicMailAddress>
                        </gmd:CI_Address>
                    </gmd:address>
                </gmd:CI_Contact>
            </gmd:contactInfo>
            <gmd:role>
                <gmd:CI_RoleCode codeList="http://standards.iso.org/iso/19139/resources/gmxCodelists.xml#CI_RoleCode" codeListValue="custodian">custodian</gmd:CI_RoleCode>
            </gmd:role>
        </gmd:CI_ResponsibleParty>
    </gmd:contact>
    <gmd:dateStamp>
        <gco:Date>2026-06-30</gco:Date>
    </gmd:dateStamp>
    <gmd:metadataStandardName>
        <gco:CharacterString>ISO 19115 / KUGI BIG SNI 8489:2018</gco:CharacterString>
    </gmd:metadataStandardName>
    <gmd:metadataStandardVersion>
        <gco:CharacterString>2018</gco:CharacterString>
    </gmd:metadataStandardVersion>
    <gmd:identificationInfo>
        <gmd:MD_DataIdentification>
            <gmd:citation>
                <gmd:CI_Citation>
                    <gmd:title>
                        <gco:CharacterString>Peta Tematik Sebaran Populasi Peternakan dan Zonasi EWS Kabupaten Banyumas 2026</gco:CharacterString>
                    </gmd:title>
                    <gmd:date>
                        <gmd:CI_Date>
                            <gmd:date>
                                <gco:Date>2026-06-01</gco:Date>
                            </gmd:date>
                            <gmd:dateType>
                                <gmd:CI_DateTypeCode codeList="http://standards.iso.org/iso/19139/resources/gmxCodelists.xml#CI_DateTypeCode" codeListValue="publication">publication</gmd:CI_DateTypeCode>
                            </gmd:dateType>
                        </gmd:CI_Date>
                    </gmd:date>
                </gmd:CI_Citation>
            </gmd:citation>
            <gmd:abstract>
                <gco:CharacterString>Dataset geospasial tematik peternakan dan kesehatan hewan Kabupaten Banyumas memuat 27 kecamatan, mencakup sebaran populasi sapi potong, sapi perah, kambing, domba, unggas, data produksi daging/susu/telur, surveilans wabah PMK dan LSD, serta lokasi fasilitas Puskeswan dan RPH.</gco:CharacterString>
            </gmd:abstract>
            <gmd:spatialRepresentationType>
                <gmd:MD_SpatialRepresentationTypeCode codeList="http://standards.iso.org/iso/19139/resources/gmxCodelists.xml#MD_SpatialRepresentationTypeCode" codeListValue="vector">vector</gmd:MD_SpatialRepresentationTypeCode>
            </gmd:spatialRepresentationType>
            <gmd:spatialResolution>
                <gmd:MD_Resolution>
                    <gmd:equivalentScale>
                        <gmd:MD_RepresentativeFraction>
                            <gmd:denominator>
                                <gco:Integer>50000</gco:Integer>
                            </gmd:denominator>
                        </gmd:MD_RepresentativeFraction>
                    </gmd:equivalentScale>
                </gmd:MD_Resolution>
            </gmd:spatialResolution>
            <gmd:language>
                <gco:CharacterString>ind</gco:CharacterString>
            </gmd:language>
            <gmd:extent>
                <gmd:EX_Extent>
                    <gmd:geographicElement>
                        <gmd:EX_GeographicBoundingBox>
                            <gmd:westBoundLongitude>
                                <gco:Decimal>108.98</gco:Decimal>
                            </gmd:westBoundLongitude>
                            <gmd:eastBoundLongitude>
                                <gco:Decimal>109.38</gco:Decimal>
                            </gmd:eastBoundLongitude>
                            <gmd:southBoundLatitude>
                                <gco:Decimal>-7.65</gco:Decimal>
                            </gmd:southBoundLatitude>
                            <gmd:northBoundLatitude>
                                <gco:Decimal>-7.25</gco:Decimal>
                            </gmd:northBoundLatitude>
                        </gmd:EX_GeographicBoundingBox>
                    </gmd:geographicElement>
                </gmd:EX_Extent>
            </gmd:extent>
        </gmd:MD_DataIdentification>
    </gmd:identificationInfo>
</gmd:MD_Metadata>`;

    triggerDownload(content, filename, 'application/xml;charset=utf-8');
    emit('showToast', `Berhasil mengunduh ${filename}`);
}

// --------------------------------------------------------
// 4. GENERATOR PAKET SPASIAL KUGI (GEOJSON)
// --------------------------------------------------------
function downloadGeoJsonKugi(): void {
    if (!can('reports.export_kugi')) return;
    const data = dataKecamatan.value;
    const filename = 'BANYUMAS_PETERNAKAN_KUGI_GEOJSON.json';

    const geojson = {
        type: 'FeatureCollection',
        name: 'BANYUMAS_PETERNAKAN_KUGI_2026',
        crs: {
            type: 'name',
            properties: {
                name: 'urn:ogc:def:crs:OGC:1.3:CRS84',
            },
        },
        features: data.map((k) => ({
            type: 'Feature',
            properties: {
                id: k.id,
                kode_kec: k.kode_kec,
                nama: k.nama,
                sapi_potong: k.sapi_potong || 0,
                sapi_perah: k.sapi_perah || 0,
                kambing: k.kambing || 0,
                domba: k.domba || 0,
                ayam_potong: k.ayam_potong || 0,
                ayam_broiler: k.ayam_broiler ?? k.ayam_potong ?? 0,
                ayam_petelur: k.ayam_petelur || 0,
                daging_sapi: k.daging_sapi || 0,
                daging_kambing: k.daging_kambing || 0,
                telur_ayam: k.telur_ayam || 0,
                susu_sapi: k.susu_sapi || 0,
                susu_liter: k.susu_liter ?? k.susu_sapi ?? 0,
                pmk: k.pmk || 0,
                lsd: k.lsd || 0,
                poskeswan: k.poskeswan || 0,
                zona: k.zona,
                last_updated: k.last_updated,
            },
            geometry: {
                type: 'Point',
                coordinates: [k.lng, k.lat],
            },
        })),
    };

    const content = JSON.stringify(geojson, null, 2);
    triggerDownload(content, filename, 'application/geo+json;charset=utf-8');
    emit('showToast', `Berhasil mengunduh ${filename}`);
}
</script>

<template>
    <div class="w-full space-y-6">
        <div>
            <h1 class="font-display font-extrabold text-2xl md:text-3xl tracking-tight text-[#171B17] dark:text-[#F5F5F5]">
                Generator Laporan &amp; Interoperabilitas Metadata
            </h1>
            <p class="text-xs text-[#6E776D] dark:text-[#B3B3B3] mt-1">
                Ekspor berkas terstandarisasi untuk Geoportal Banyumas dan Laporan Triwulanan
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-5 w-full">
            <!-- Kartu 1: Laporan Excel Multi-Sheet -->
            <div class="bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-xl p-6 space-y-3 hover:border-emerald-500/40 dark:hover:border-[#00D084]/40 transition-colors shadow-sm flex flex-col justify-between">
                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <div class="flex items-center gap-2.5 text-emerald-600 dark:text-[#00D084]">
                            <FileDown class="w-5 h-5 shrink-0" />
                            <h3 class="font-display font-bold text-base text-[#171B17] dark:text-[#F5F5F5]">Excel Multi-Sheet (.xlsx, Live Database)</h3>
                        </div>
                        <span class="text-[10px] font-mono font-semibold uppercase tracking-wider px-2 py-0.5 rounded bg-emerald-500/10 text-emerald-700 dark:text-[#00D084] border border-emerald-500/30">
                            Tahun {{ resolvedExportYear }}
                        </span>
                    </div>
                    <p class="text-xs text-[#6E776D] dark:text-[#B3B3B3] leading-relaxed">
                        Buku kerja Excel resmi (<span class="font-mono font-semibold text-[#171B17] dark:text-[#F5F5F5]">.xlsx</span>) langsung dari basis data PostgreSQL memuat <span class="font-mono tabular-nums text-[#171B17] dark:text-[#F5F5F5] font-semibold">5</span> sheet terpisah: Ringkasan Eksekutif, Populasi <span class="font-mono tabular-nums text-[#171B17] dark:text-[#F5F5F5] font-semibold">27</span> Kecamatan, Produksi Peternakan, Surveilans EWS, dan Sebaran Fasilitas RPH.
                    </p>
                </div>
                <div class="space-y-2 pt-1">
                    <button
                        type="button"
                        :disabled="!can('reports.export_excel')"
                        @click="downloadMultiSheetExcel"
                        class="w-full h-10 rounded-lg bg-[#171B17] dark:bg-[#00D084] hover:bg-[#2A2E2A] dark:hover:bg-[#00B98B] text-white dark:text-[#090909] text-xs font-bold flex items-center justify-center gap-2 transition-colors cursor-pointer shadow-xs disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <Lock v-if="!can('reports.export_excel')" class="w-3.5 h-3.5" />
                        <Download v-else class="w-4 h-4" />
                        <span>{{ can('reports.export_excel') ? `Unduh Excel Multi-Sheet (.xlsx)` : 'Akses Dibatasi' }}</span>
                    </button>
                    <p v-if="!can('reports.export_excel')" class="text-[11px] text-amber-600 dark:text-amber-400">
                        Akses Dibatasi: Peran Anda tidak memiliki izin ekspor Excel (<span class="font-mono">reports.export_excel</span>).
                    </p>
                </div>
            </div>

            <!-- Kartu 2: Dokumen PDF Resmi -->
            <div class="bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-xl p-6 space-y-3 hover:border-emerald-500/40 dark:hover:border-[#00D084]/40 transition-colors shadow-sm flex flex-col justify-between">
                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <div class="flex items-center gap-2.5 text-teal-600 dark:text-teal-400">
                            <FileText class="w-5 h-5 shrink-0" />
                            <h3 class="font-display font-bold text-base text-[#171B17] dark:text-[#F5F5F5]">Ringkasan Eksekutif + Lampiran Produksi (PDF A4 Landscape)</h3>
                        </div>
                        <span class="text-[10px] font-mono font-semibold uppercase tracking-wider px-2 py-0.5 rounded bg-teal-500/10 text-teal-700 dark:text-teal-300 border border-teal-500/30">
                            Tahun {{ resolvedExportYear }}
                        </span>
                    </div>
                    <p class="text-xs text-[#6E776D] dark:text-[#B3B3B3] leading-relaxed">
                        Dokumen resmi berstempel dinas format PDF A4 Landscape memuat Ringkasan Eksekutif, indikator utama, analisis zonasi EWS, Lampiran Produksi (daging, telur, susu), dan lembar pengesahan.
                    </p>
                </div>
                <div class="space-y-2 pt-1">
                    <button
                        type="button"
                        :disabled="!can('reports.export_pdf')"
                        @click="downloadRingkasanEksekutif"
                        class="w-full h-10 rounded-lg bg-[#F4F5F2] dark:bg-[#181818] border border-teal-500/30 hover:border-teal-500 text-teal-700 dark:text-teal-400 hover:text-teal-800 dark:hover:text-teal-300 text-xs font-semibold flex items-center justify-center gap-2 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <Lock v-if="!can('reports.export_pdf')" class="w-3.5 h-3.5" />
                        <Download v-else class="w-4 h-4" />
                        <span>{{ can('reports.export_pdf') ? 'Unduh Laporan Resmi Eksekutif (PDF)' : 'Akses Dibatasi' }}</span>
                    </button>
                    <p v-if="!can('reports.export_pdf')" class="text-[11px] text-amber-600 dark:text-amber-400">
                        Akses Dibatasi: Peran Anda tidak memiliki izin ekspor PDF (<span class="font-mono">reports.export_pdf</span>).
                    </p>
                </div>
            </div>

            <!-- Kartu 3: Metadata ISO 19115 XML -->
            <div class="bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-xl p-6 space-y-3 hover:border-emerald-500/40 dark:hover:border-[#00D084]/40 transition-colors shadow-sm flex flex-col justify-between">
                <div class="space-y-3">
                    <div class="flex items-center gap-2.5 text-amber-600 dark:text-amber-400">
                        <Compass class="w-5 h-5 shrink-0" />
                        <h3 class="font-display font-bold text-base text-[#171B17] dark:text-[#F5F5F5]">Metadata Geospasial ISO 19115 (XML)</h3>
                    </div>
                    <p class="text-xs text-[#6E776D] dark:text-[#B3B3B3] leading-relaxed">
                        Format XML resmi KAK Bagian 4.d untuk interoperabilitas panen katalog (harvesting) Geoportal Kabupaten Banyumas.
                    </p>
                </div>
                <div class="space-y-2 pt-1">
                    <button
                        type="button"
                        :disabled="!can('reports.export_iso_xml')"
                        @click="downloadMetadataXml"
                        class="w-full h-10 rounded-lg bg-[#F4F5F2] dark:bg-[#181818] border border-amber-500/30 hover:border-amber-500 text-amber-700 dark:text-amber-400 hover:text-amber-800 dark:hover:text-amber-300 text-xs font-semibold flex items-center justify-center gap-2 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <Lock v-if="!can('reports.export_iso_xml')" class="w-3.5 h-3.5" />
                        <Download v-else class="w-4 h-4" />
                        <span>{{ can('reports.export_iso_xml') ? 'Unduh Metadata XML' : 'Akses Dibatasi' }}</span>
                    </button>
                    <p v-if="!can('reports.export_iso_xml')" class="text-[11px] text-amber-600 dark:text-amber-400">
                        Akses Dibatasi: Peran Anda tidak memiliki izin ekspor Metadata XML (<span class="font-mono">reports.export_iso_xml</span>).
                    </p>
                </div>
            </div>

            <!-- Kartu 4: Shapefile KUGI (.zip / GeoJSON) -->
            <div class="bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-xl p-6 space-y-3 hover:border-emerald-500/40 dark:hover:border-[#00D084]/40 transition-colors shadow-sm flex flex-col justify-between">
                <div class="space-y-3">
                    <div class="flex items-center gap-2.5 text-emerald-600 dark:text-[#00D084]">
                        <Layers class="w-5 h-5 shrink-0" />
                        <h3 class="font-display font-bold text-base text-[#171B17] dark:text-[#F5F5F5]">Paket Geospasial KUGI (GeoJSON)</h3>
                    </div>
                    <p class="text-xs text-[#6E776D] dark:text-[#B3B3B3] leading-relaxed">
                        Unsur ADMINISTRASI_AR_PETERNAKAN lengkap atribut 27 kecamatan proyeksi SRGI2013-WGS84 standar KUGI BIG SNI.
                    </p>
                </div>
                <div class="space-y-2 pt-1">
                    <button
                        type="button"
                        :disabled="!can('reports.export_kugi')"
                        @click="downloadGeoJsonKugi"
                        class="w-full h-10 rounded-lg bg-[#F4F5F2] dark:bg-[#181818] border border-emerald-500/30 hover:border-[#00D084] text-emerald-700 dark:text-[#00D084] hover:text-emerald-800 dark:hover:text-emerald-300 text-xs font-semibold flex items-center justify-center gap-2 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <Lock v-if="!can('reports.export_kugi')" class="w-3.5 h-3.5" />
                        <Download v-else class="w-4 h-4" />
                        <span>{{ can('reports.export_kugi') ? 'Unduh Paket GeoJSON KUGI' : 'Akses Dibatasi' }}</span>
                    </button>
                    <p v-if="!can('reports.export_kugi')" class="text-[11px] text-amber-600 dark:text-amber-400">
                        Akses Dibatasi: Peran Anda tidak memiliki izin ekspor KUGI (<span class="font-mono">reports.export_kugi</span>).
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
