/**
 * Data 331 Desa & Kelurahan Resmi Kabupaten Banyumas
 * Sinkron 100% dengan Official GeoJSON BIG/BPS & KAK/PRD Ternakverse
 * Terdistribusi presisi di 27 Kecamatan
 * BERKAS-UTUH: banyumasDesaData.ts
 */

import { EMPTY_LIVESTOCK_METRICS, resolveEwsThresholds, type EwsThresholdPolicy } from './banyumasData';

export interface DesaData {
    population_sources?: Record<string, number>;
    population_pending?: boolean;
    id: string; // kode_kd (e.g. 33.02.05.2001)
    kode_kd: string;
    nama: string;
    jenis: 'Desa' | 'Kelurahan';
    kecamatan_id: string;
    kecamatan_nama: string;
    kode_kec: string;
    lat: number;
    lng: number;

    // Populasi (ekor)
    ayam_potong: number;
    ayam_petelur: number;
    kambing: number;
    kambing_perah?: number;
    domba: number;
    sapi_perah: number;
    sapi_potong: number;
    populasi_total?: number | null;

    // Produksi (kg & liter)
    telur_ayam: number;
    daging_ayam: number;
    daging_sapi: number;
    daging_kambing: number;
    daging_domba: number;
    susu_sapi: number;
    susu_kambing: number;
    susu_domba: number;
    produksi_total?: number;

    // Penyakit (kasus)
    pmk: number;
    lsd: number;
    kasus_aktif?: number;
    kasus_total?: number;
    kasus_tahun?: number;

    // Status EWS (opsional dari backend)
    status_zonasi_ews?: 'MERAH' | 'KUNING' | 'HIJAU' | string;
    zona?: 'merah' | 'kuning' | 'hijau' | string;

    // Fasilitas (unit Puskeswan & RPH)
    poskeswan: number;      // unit Puskeswan (key legacy kompatibilitas)
    puskeswan?: number;     // alias Puskeswan
    rph?: number;
}

type DesaGeometry = Pick<DesaData, 'id' | 'kode_kd' | 'nama' | 'jenis' | 'kecamatan_id' | 'kecamatan_nama' | 'kode_kec' | 'lat' | 'lng'>;

const desaGeometry: DesaGeometry[] = [
    { id: "33.02.02.2006", kode_kd: "33.02.02.2006", nama: "Banteran", jenis: "Desa", kecamatan_id: "wangon", kecamatan_nama: "Wangon", kode_kec: "33.02.02", lat: -7.50368, lng: 109.06881 },
    { id: "33.02.02.2009", kode_kd: "33.02.02.2009", nama: "Cikakak", jenis: "Desa", kecamatan_id: "wangon", kecamatan_nama: "Wangon", kode_kec: "33.02.02", lat: -7.47432, lng: 109.04823 },
    { id: "33.02.02.2007", kode_kd: "33.02.02.2007", nama: "Jambu", jenis: "Desa", kecamatan_id: "wangon", kecamatan_nama: "Wangon", kode_kec: "33.02.02", lat: -7.49447, lng: 109.0686 },
    { id: "33.02.02.2008", kode_kd: "33.02.02.2008", nama: "Jurangbahas", jenis: "Desa", kecamatan_id: "wangon", kecamatan_nama: "Wangon", kode_kec: "33.02.02", lat: -7.49844, lng: 109.04082 },
    { id: "33.02.02.2004", kode_kd: "33.02.02.2004", nama: "Klapagading", jenis: "Desa", kecamatan_id: "wangon", kecamatan_nama: "Wangon", kode_kec: "33.02.02", lat: -7.52339, lng: 109.06893 },
    { id: "33.02.02.2012", kode_kd: "33.02.02.2012", nama: "Klapagading Kulon", jenis: "Desa", kecamatan_id: "wangon", kecamatan_nama: "Wangon", kode_kec: "33.02.02", lat: -7.5306, lng: 109.05776 },
    { id: "33.02.02.2003", kode_kd: "33.02.02.2003", nama: "Pengadegan", jenis: "Desa", kecamatan_id: "wangon", kecamatan_nama: "Wangon", kode_kec: "33.02.02", lat: -7.54955, lng: 109.07598 },
    { id: "33.02.02.2001", kode_kd: "33.02.02.2001", nama: "Randegan", jenis: "Desa", kecamatan_id: "wangon", kecamatan_nama: "Wangon", kode_kec: "33.02.02", lat: -7.53233, lng: 109.03378 },
    { id: "33.02.02.2002", kode_kd: "33.02.02.2002", nama: "Rawaheng", jenis: "Desa", kecamatan_id: "wangon", kecamatan_nama: "Wangon", kode_kec: "33.02.02", lat: -7.54574, lng: 109.0454 },
    { id: "33.02.02.2005", kode_kd: "33.02.02.2005", nama: "Wangon", jenis: "Desa", kecamatan_id: "wangon", kecamatan_nama: "Wangon", kode_kec: "33.02.02", lat: -7.517, lng: 109.04116 },
    { id: "33.02.02.2011", kode_kd: "33.02.02.2011", nama: "Windunegara", jenis: "Desa", kecamatan_id: "wangon", kecamatan_nama: "Wangon", kode_kec: "33.02.02", lat: -7.45925, lng: 109.07109 },
    { id: "33.02.02.2010", kode_kd: "33.02.02.2010", nama: "Wlahar", jenis: "Desa", kecamatan_id: "wangon", kecamatan_nama: "Wangon", kode_kec: "33.02.02", lat: -7.4731, lng: 109.07622 },
    { id: "33.02.17.2008", kode_kd: "33.02.17.2008", nama: "Batuanten", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.43586, lng: 109.13119 },
    { id: "33.02.17.2012", kode_kd: "33.02.17.2012", nama: "Cikidang", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.40444, lng: 109.12119 },
    { id: "33.02.17.2010", kode_kd: "33.02.17.2010", nama: "Cilongok", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.41403, lng: 109.14507 },
    { id: "33.02.17.2009", kode_kd: "33.02.17.2009", nama: "Cipete", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.41808, lng: 109.12695 },
    { id: "33.02.17.2019", kode_kd: "33.02.17.2019", nama: "Gununglurah", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.34269, lng: 109.15297 },
    { id: "33.02.17.2002", kode_kd: "33.02.17.2002", nama: "Jatisaba", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.45893, lng: 109.15122 },
    { id: "33.02.17.2014", kode_kd: "33.02.17.2014", nama: "Kalisari", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.38659, lng: 109.11139 },
    { id: "33.02.17.2013", kode_kd: "33.02.17.2013", nama: "Karanglo", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.39016, lng: 109.11907 },
    { id: "33.02.17.2003", kode_kd: "33.02.17.2003", nama: "Kasegeran", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.44122, lng: 109.13847 },
    { id: "33.02.17.2005", kode_kd: "33.02.17.2005", nama: "Langgongsari", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.40876, lng: 109.16979 },
    { id: "33.02.17.2006", kode_kd: "33.02.17.2006", nama: "Pageraji", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.41746, lng: 109.1595 },
    { id: "33.02.17.2016", kode_kd: "33.02.17.2016", nama: "Panembangan", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.37896, lng: 109.12909 },
    { id: "33.02.17.2001", kode_kd: "33.02.17.2001", nama: "Panusupan", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.45536, lng: 109.17718 },
    { id: "33.02.17.2004", kode_kd: "33.02.17.2004", nama: "Pejogol", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.43078, lng: 109.17544 },
    { id: "33.02.17.2011", kode_kd: "33.02.17.2011", nama: "Pernasidi", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.40124, lng: 109.13388 },
    { id: "33.02.17.2017", kode_kd: "33.02.17.2017", nama: "Rancamaya", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.38622, lng: 109.14705 },
    { id: "33.02.17.2018", kode_kd: "33.02.17.2018", nama: "Sambirata", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.32599, lng: 109.13577 },
    { id: "33.02.17.2020", kode_kd: "33.02.17.2020", nama: "Sokawera", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.33256, lng: 109.16321 },
    { id: "33.02.17.2007", kode_kd: "33.02.17.2007", nama: "Sudimara", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.4264, lng: 109.14274 },
    { id: "33.02.17.2015", kode_kd: "33.02.17.2015", nama: "Karangtengah", jenis: "Desa", kecamatan_id: "cilongok", kecamatan_nama: "Cilongok", kode_kec: "33.02.17", lat: -7.35269, lng: 109.12584 },
    { id: "33.02.14.2011", kode_kd: "33.02.14.2011", nama: "Ajibarang Kulon", jenis: "Desa", kecamatan_id: "ajibarang", kecamatan_nama: "Ajibarang", kode_kec: "33.02.14", lat: -7.40903, lng: 109.07154 },
    { id: "33.02.14.2012", kode_kd: "33.02.14.2012", nama: "Ajibarang Wetan", jenis: "Desa", kecamatan_id: "ajibarang", kecamatan_nama: "Ajibarang", kode_kec: "33.02.14", lat: -7.41067, lng: 109.07982 },
    { id: "33.02.14.2005", kode_kd: "33.02.14.2005", nama: "Banjarsari", jenis: "Desa", kecamatan_id: "ajibarang", kecamatan_nama: "Ajibarang", kode_kec: "33.02.14", lat: -7.41294, lng: 109.11273 },
    { id: "33.02.14.2015", kode_kd: "33.02.14.2015", nama: "Ciberung", jenis: "Desa", kecamatan_id: "ajibarang", kecamatan_nama: "Ajibarang", kode_kec: "33.02.14", lat: -7.39336, lng: 109.0686 },
    { id: "33.02.14.2001", kode_kd: "33.02.14.2001", nama: "Darmakradenan", jenis: "Desa", kecamatan_id: "ajibarang", kecamatan_nama: "Ajibarang", kode_kec: "33.02.14", lat: -7.4199, lng: 109.03546 },
    { id: "33.02.14.2004", kode_kd: "33.02.14.2004", nama: "Jingkang", jenis: "Desa", kecamatan_id: "ajibarang", kecamatan_nama: "Ajibarang", kode_kec: "33.02.14", lat: -7.44038, lng: 109.11088 },
    { id: "33.02.14.2006", kode_kd: "33.02.14.2006", nama: "Kalibenda", jenis: "Desa", kecamatan_id: "ajibarang", kecamatan_nama: "Ajibarang", kode_kec: "33.02.14", lat: -7.41462, lng: 109.10281 },
    { id: "33.02.14.2009", kode_kd: "33.02.14.2009", nama: "Karangbawang", jenis: "Desa", kecamatan_id: "ajibarang", kecamatan_nama: "Ajibarang", kode_kec: "33.02.14", lat: -7.43192, lng: 109.05982 },
    { id: "33.02.14.2010", kode_kd: "33.02.14.2010", nama: "Kracak", jenis: "Desa", kecamatan_id: "ajibarang", kecamatan_nama: "Ajibarang", kode_kec: "33.02.14", lat: -7.4087, lng: 109.05674 },
    { id: "33.02.14.2013", kode_kd: "33.02.14.2013", nama: "Lesmana", jenis: "Desa", kecamatan_id: "ajibarang", kecamatan_nama: "Ajibarang", kode_kec: "33.02.14", lat: -7.40287, lng: 109.09813 },
    { id: "33.02.14.2008", kode_kd: "33.02.14.2008", nama: "Pancasan", jenis: "Desa", kecamatan_id: "ajibarang", kecamatan_nama: "Ajibarang", kode_kec: "33.02.14", lat: -7.42779, lng: 109.07721 },
    { id: "33.02.14.2007", kode_kd: "33.02.14.2007", nama: "Pancurendang", jenis: "Desa", kecamatan_id: "ajibarang", kecamatan_nama: "Ajibarang", kode_kec: "33.02.14", lat: -7.41254, lng: 109.09354 },
    { id: "33.02.14.2014", kode_kd: "33.02.14.2014", nama: "Pandansari", jenis: "Desa", kecamatan_id: "ajibarang", kecamatan_nama: "Ajibarang", kode_kec: "33.02.14", lat: -7.39532, lng: 109.08304 },
    { id: "33.02.14.2003", kode_kd: "33.02.14.2003", nama: "Sawangan", jenis: "Desa", kecamatan_id: "ajibarang", kecamatan_nama: "Ajibarang", kode_kec: "33.02.14", lat: -7.43656, lng: 109.09827 },
    { id: "33.02.14.2002", kode_kd: "33.02.14.2002", nama: "Tipar Kidul", jenis: "Desa", kecamatan_id: "ajibarang", kecamatan_nama: "Ajibarang", kode_kec: "33.02.14", lat: -7.44073, lng: 109.05533 },
    { id: "33.02.04.2003", kode_kd: "33.02.04.2003", nama: "Banjarparakan", jenis: "Desa", kecamatan_id: "rawalo", kecamatan_nama: "Rawalo", kode_kec: "33.02.04", lat: -7.54004, lng: 109.16098 },
    { id: "33.02.04.2001", kode_kd: "33.02.04.2001", nama: "Losari", jenis: "Desa", kecamatan_id: "rawalo", kecamatan_nama: "Rawalo", kode_kec: "33.02.04", lat: -7.56737, lng: 109.15274 },
    { id: "33.02.04.2002", kode_kd: "33.02.04.2002", nama: "Menganti", jenis: "Desa", kecamatan_id: "rawalo", kecamatan_nama: "Rawalo", kode_kec: "33.02.04", lat: -7.54017, lng: 109.15431 },
    { id: "33.02.04.2007", kode_kd: "33.02.04.2007", nama: "Pesawahan", jenis: "Desa", kecamatan_id: "rawalo", kecamatan_nama: "Rawalo", kode_kec: "33.02.04", lat: -7.52507, lng: 109.16301 },
    { id: "33.02.04.2004", kode_kd: "33.02.04.2004", nama: "Rawalo", jenis: "Desa", kecamatan_id: "rawalo", kecamatan_nama: "Rawalo", kode_kec: "33.02.04", lat: -7.53348, lng: 109.17488 },
    { id: "33.02.04.2009", kode_kd: "33.02.04.2009", nama: "Sanggreman", jenis: "Desa", kecamatan_id: "rawalo", kecamatan_nama: "Rawalo", kode_kec: "33.02.04", lat: -7.51159, lng: 109.13631 },
    { id: "33.02.04.2006", kode_kd: "33.02.04.2006", nama: "Sidamulih", jenis: "Desa", kecamatan_id: "rawalo", kecamatan_nama: "Rawalo", kode_kec: "33.02.04", lat: -7.5118, lng: 109.1744 },
    { id: "33.02.04.2005", kode_kd: "33.02.04.2005", nama: "Tambaknegara", jenis: "Desa", kecamatan_id: "rawalo", kecamatan_nama: "Rawalo", kode_kec: "33.02.04", lat: -7.51564, lng: 109.18872 },
    { id: "33.02.04.2008", kode_kd: "33.02.04.2008", nama: "Tipar", jenis: "Desa", kecamatan_id: "rawalo", kecamatan_nama: "Rawalo", kode_kec: "33.02.04", lat: -7.50057, lng: 109.15067 },
    { id: "33.02.21.2010", kode_kd: "33.02.21.2010", nama: "Banjarsari Kulon", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.35946, lng: 109.24835 },
    { id: "33.02.21.2011", kode_kd: "33.02.21.2011", nama: "Banjarsari Wetan", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.35363, lng: 109.25617 },
    { id: "33.02.21.2012", kode_kd: "33.02.21.2012", nama: "Banteran", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.36249, lng: 109.26574 },
    { id: "33.02.21.2013", kode_kd: "33.02.21.2013", nama: "Ciberem", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.36352, lng: 109.28107 },
    { id: "33.02.21.2009", kode_kd: "33.02.21.2009", nama: "Datar", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.36982, lng: 109.25554 },
    { id: "33.02.21.2016", kode_kd: "33.02.21.2016", nama: "Gandatapa", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.28426, lng: 109.24556 },
    { id: "33.02.21.2008", kode_kd: "33.02.21.2008", nama: "Karanggintung", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.37868, lng: 109.24944 },
    { id: "33.02.21.2002", kode_kd: "33.02.21.2002", nama: "Karangturi", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.38567, lng: 109.29456 },
    { id: "33.02.21.2007", kode_kd: "33.02.21.2007", nama: "Kawungcarang", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.38067, lng: 109.25655 },
    { id: "33.02.21.2006", kode_kd: "33.02.21.2006", nama: "Kebanggan", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.37775, lng: 109.26663 },
    { id: "33.02.21.2019", kode_kd: "33.02.21.2019", nama: "Kedungmalang", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.3915, lng: 109.25195 },
    { id: "33.02.21.2017", kode_kd: "33.02.21.2017", nama: "Kotayasa", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.33502, lng: 109.25166 },
    { id: "33.02.21.2018", kode_kd: "33.02.21.2018", nama: "Limpakuwus", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.28004, lng: 109.23754 },
    { id: "33.02.21.2015", kode_kd: "33.02.21.2015", nama: "Sikapat", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.32521, lng: 109.27298 },
    { id: "33.02.21.2001", kode_kd: "33.02.21.2001", nama: "Silado", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.383, lng: 109.30091 },
    { id: "33.02.21.2004", kode_kd: "33.02.21.2004", nama: "Sumbang", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.37762, lng: 109.27957 },
    { id: "33.02.21.2014", kode_kd: "33.02.21.2014", nama: "Susukan", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.36642, lng: 109.29099 },
    { id: "33.02.21.2005", kode_kd: "33.02.21.2005", nama: "Tambaksogra", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.38869, lng: 109.26201 },
    { id: "33.02.21.2003", kode_kd: "33.02.21.2003", nama: "Karangcegak", jenis: "Desa", kecamatan_id: "sumbang", kecamatan_nama: "Sumbang", kode_kec: "33.02.21", lat: -7.38641, lng: 109.28451 },
    { id: "33.02.06.2012", kode_kd: "33.02.06.2012", nama: "Alasmalang", jenis: "Desa", kecamatan_id: "kemranjen", kecamatan_nama: "Kemranjen", kode_kec: "33.02.06", lat: -7.58593, lng: 109.30898 },
    { id: "33.02.06.2001", kode_kd: "33.02.06.2001", nama: "Grujugan", jenis: "Desa", kecamatan_id: "kemranjen", kecamatan_nama: "Kemranjen", kode_kec: "33.02.06", lat: -7.61584, lng: 109.26758 },
    { id: "33.02.06.2014", kode_kd: "33.02.06.2014", nama: "Karanggintung", jenis: "Desa", kecamatan_id: "kemranjen", kecamatan_nama: "Kemranjen", kode_kec: "33.02.06", lat: -7.56566, lng: 109.3455 },
    { id: "33.02.06.2008", kode_kd: "33.02.06.2008", nama: "Karangjati", jenis: "Desa", kecamatan_id: "kemranjen", kecamatan_nama: "Kemranjen", kode_kec: "33.02.06", lat: -7.59999, lng: 109.30691 },
    { id: "33.02.06.2015", kode_kd: "33.02.06.2015", nama: "Karangsalam", jenis: "Desa", kecamatan_id: "kemranjen", kecamatan_nama: "Kemranjen", kode_kec: "33.02.06", lat: -7.56305, lng: 109.31772 },
    { id: "33.02.06.2009", kode_kd: "33.02.06.2009", nama: "Kebarongan", jenis: "Desa", kecamatan_id: "kemranjen", kecamatan_nama: "Kemranjen", kode_kec: "33.02.06", lat: -7.59664, lng: 109.29029 },
    { id: "33.02.06.2006", kode_kd: "33.02.06.2006", nama: "Kecila", jenis: "Desa", kecamatan_id: "kemranjen", kecamatan_nama: "Kemranjen", kode_kec: "33.02.06", lat: -7.59713, lng: 109.31419 },
    { id: "33.02.06.2005", kode_kd: "33.02.06.2005", nama: "Kedungpring", jenis: "Desa", kecamatan_id: "kemranjen", kecamatan_nama: "Kemranjen", kode_kec: "33.02.06", lat: -7.60271, lng: 109.33424 },
    { id: "33.02.06.2007", kode_kd: "33.02.06.2007", nama: "Nusamangir", jenis: "Desa", kecamatan_id: "kemranjen", kecamatan_nama: "Kemranjen", kode_kec: "33.02.06", lat: -7.61276, lng: 109.30647 },
    { id: "33.02.06.2011", kode_kd: "33.02.06.2011", nama: "Pageralang", jenis: "Desa", kecamatan_id: "kemranjen", kecamatan_nama: "Kemranjen", kode_kec: "33.02.06", lat: -7.57468, lng: 109.28873 },
    { id: "33.02.06.2013", kode_kd: "33.02.06.2013", nama: "Petarangan", jenis: "Desa", kecamatan_id: "kemranjen", kecamatan_nama: "Kemranjen", kode_kec: "33.02.06", lat: -7.57873, lng: 109.32737 },
    { id: "33.02.06.2003", kode_kd: "33.02.06.2003", nama: "Sibalung", jenis: "Desa", kecamatan_id: "kemranjen", kecamatan_nama: "Kemranjen", kode_kec: "33.02.06", lat: -7.62244, lng: 109.31379 },
    { id: "33.02.06.2004", kode_kd: "33.02.06.2004", nama: "Sibrama", jenis: "Desa", kecamatan_id: "kemranjen", kecamatan_nama: "Kemranjen", kode_kec: "33.02.06", lat: -7.61291, lng: 109.3256 },
    { id: "33.02.06.2010", kode_kd: "33.02.06.2010", nama: "Sidamulya", jenis: "Desa", kecamatan_id: "kemranjen", kecamatan_nama: "Kemranjen", kode_kec: "33.02.06", lat: -7.59167, lng: 109.27308 },
    { id: "33.02.06.2002", kode_kd: "33.02.06.2002", nama: "Sirau", jenis: "Desa", kecamatan_id: "kemranjen", kecamatan_nama: "Kemranjen", kode_kec: "33.02.06", lat: -7.6188, lng: 109.28699 },
    { id: "33.02.03.2006", kode_kd: "33.02.03.2006", nama: "Adisara", jenis: "Desa", kecamatan_id: "jatilawang", kecamatan_nama: "Jatilawang", kode_kec: "33.02.03", lat: -7.54308, lng: 109.12838 },
    { id: "33.02.03.2008", kode_kd: "33.02.03.2008", nama: "Bantar", jenis: "Desa", kecamatan_id: "jatilawang", kecamatan_nama: "Jatilawang", kode_kec: "33.02.03", lat: -7.54489, lng: 109.08654 },
    { id: "33.02.03.2011", kode_kd: "33.02.03.2011", nama: "Gentawangi", jenis: "Desa", kecamatan_id: "jatilawang", kecamatan_nama: "Jatilawang", kode_kec: "33.02.03", lat: -7.52029, lng: 109.12486 },
    { id: "33.02.03.2001", kode_kd: "33.02.03.2001", nama: "Gunung Wetan", jenis: "Desa", kecamatan_id: "jatilawang", kecamatan_nama: "Jatilawang", kode_kec: "33.02.03", lat: -7.56238, lng: 109.09821 },
    { id: "33.02.03.2004", kode_kd: "33.02.03.2004", nama: "Karanganyar", jenis: "Desa", kecamatan_id: "jatilawang", kecamatan_nama: "Jatilawang", kode_kec: "33.02.03", lat: -7.54414, lng: 109.14238 },
    { id: "33.02.03.2003", kode_kd: "33.02.03.2003", nama: "Karanglewas", jenis: "Desa", kecamatan_id: "jatilawang", kecamatan_nama: "Jatilawang", kode_kec: "33.02.03", lat: -7.56177, lng: 109.13657 },
    { id: "33.02.03.2007", kode_kd: "33.02.03.2007", nama: "Kedungwringin", jenis: "Desa", kecamatan_id: "jatilawang", kecamatan_nama: "Jatilawang", kode_kec: "33.02.03", lat: -7.54982, lng: 109.11781 },
    { id: "33.02.03.2005", kode_kd: "33.02.03.2005", nama: "Margasana", jenis: "Desa", kecamatan_id: "jatilawang", kecamatan_nama: "Jatilawang", kode_kec: "33.02.03", lat: -7.53025, lng: 109.13768 },
    { id: "33.02.03.2002", kode_kd: "33.02.03.2002", nama: "Pekuncen", jenis: "Desa", kecamatan_id: "jatilawang", kecamatan_nama: "Jatilawang", kode_kec: "33.02.03", lat: -7.56399, lng: 109.11309 },
    { id: "33.02.03.2009", kode_kd: "33.02.03.2009", nama: "Tinggarjaya", jenis: "Desa", kecamatan_id: "jatilawang", kecamatan_nama: "Jatilawang", kode_kec: "33.02.03", lat: -7.53263, lng: 109.09107 },
    { id: "33.02.03.2010", kode_kd: "33.02.03.2010", nama: "Tunjung", jenis: "Desa", kecamatan_id: "jatilawang", kecamatan_nama: "Jatilawang", kode_kec: "33.02.03", lat: -7.52117, lng: 109.11252 },
    { id: "33.02.07.2010", kode_kd: "33.02.07.2010", nama: "Banjarpanepen", jenis: "Desa", kecamatan_id: "sumpiuh", kecamatan_nama: "Sumpiuh", kode_kec: "33.02.07", lat: -7.56303, lng: 109.37708 },
    { id: "33.02.07.2009", kode_kd: "33.02.07.2009", nama: "Bogangin", jenis: "Desa", kecamatan_id: "sumpiuh", kecamatan_nama: "Sumpiuh", kode_kec: "33.02.07", lat: -7.57204, lng: 109.39159 },
    { id: "33.02.07.2003", kode_kd: "33.02.07.2003", nama: "Karanggedang", jenis: "Desa", kecamatan_id: "sumpiuh", kecamatan_nama: "Sumpiuh", kode_kec: "33.02.07", lat: -7.64332, lng: 109.36178 },
    { id: "33.02.07.1012", kode_kd: "33.02.07.1012", nama: "Kebokura", jenis: "Kelurahan", kecamatan_id: "sumpiuh", kecamatan_nama: "Sumpiuh", kode_kec: "33.02.07", lat: -7.60734, lng: 109.35242 },
    { id: "33.02.07.2004", kode_kd: "33.02.07.2004", nama: "Kemiri", jenis: "Desa", kecamatan_id: "sumpiuh", kecamatan_nama: "Sumpiuh", kode_kec: "33.02.07", lat: -7.62722, lng: 109.35774 },
    { id: "33.02.07.2011", kode_kd: "33.02.07.2011", nama: "Ketanda", jenis: "Desa", kecamatan_id: "sumpiuh", kecamatan_nama: "Sumpiuh", kode_kec: "33.02.07", lat: -7.57757, lng: 109.3532 },
    { id: "33.02.07.1014", kode_kd: "33.02.07.1014", nama: "Kradenan", jenis: "Kelurahan", kecamatan_id: "sumpiuh", kecamatan_nama: "Sumpiuh", kode_kec: "33.02.07", lat: -7.61147, lng: 109.37518 },
    { id: "33.02.07.2006", kode_kd: "33.02.07.2006", nama: "Kuntili", jenis: "Desa", kecamatan_id: "sumpiuh", kecamatan_nama: "Sumpiuh", kode_kec: "33.02.07", lat: -7.62845, lng: 109.34657 },
    { id: "33.02.07.2007", kode_kd: "33.02.07.2007", nama: "Lebeng", jenis: "Desa", kecamatan_id: "sumpiuh", kecamatan_nama: "Sumpiuh", kode_kec: "33.02.07", lat: -7.60539, lng: 109.34284 },
    { id: "33.02.07.2001", kode_kd: "33.02.07.2001", nama: "Nusadadi", jenis: "Desa", kecamatan_id: "sumpiuh", kecamatan_nama: "Sumpiuh", kode_kec: "33.02.07", lat: -7.65145, lng: 109.38074 },
    { id: "33.02.07.2005", kode_kd: "33.02.07.2005", nama: "Pandak", jenis: "Desa", kecamatan_id: "sumpiuh", kecamatan_nama: "Sumpiuh", kode_kec: "33.02.07", lat: -7.62082, lng: 109.34029 },
    { id: "33.02.07.2002", kode_kd: "33.02.07.2002", nama: "Selandaka", jenis: "Desa", kecamatan_id: "sumpiuh", kecamatan_nama: "Sumpiuh", kode_kec: "33.02.07", lat: -7.6274, lng: 109.37113 },
    { id: "33.02.07.2008", kode_kd: "33.02.07.2008", nama: "Selanegara", jenis: "Desa", kecamatan_id: "sumpiuh", kecamatan_nama: "Sumpiuh", kode_kec: "33.02.07", lat: -7.59864, lng: 109.36664 },
    { id: "33.02.07.1013", kode_kd: "33.02.07.1013", nama: "Sumpiuh", jenis: "Kelurahan", kecamatan_id: "sumpiuh", kecamatan_nama: "Sumpiuh", kode_kec: "33.02.07", lat: -7.62278, lng: 109.37137 },
    { id: "33.02.05.2001", kode_kd: "33.02.05.2001", nama: "Adisana", jenis: "Desa", kecamatan_id: "kebasen", kecamatan_nama: "Kebasen", kode_kec: "33.02.05", lat: -7.57851, lng: 109.2669 },
    { id: "33.02.05.2002", kode_kd: "33.02.05.2002", nama: "Bangsa", jenis: "Desa", kecamatan_id: "kebasen", kecamatan_nama: "Kebasen", kode_kec: "33.02.05", lat: -7.57355, lng: 109.25126 },
    { id: "33.02.05.2008", kode_kd: "33.02.05.2008", nama: "Cindaga", jenis: "Desa", kecamatan_id: "kebasen", kecamatan_nama: "Kebasen", kode_kec: "33.02.05", lat: -7.54794, lng: 109.18835 },
    { id: "33.02.05.2010", kode_kd: "33.02.05.2010", nama: "Gambarsari", jenis: "Desa", kecamatan_id: "kebasen", kecamatan_nama: "Kebasen", kode_kec: "33.02.05", lat: -7.52871, lng: 109.21273 },
    { id: "33.02.05.2007", kode_kd: "33.02.05.2007", nama: "Kalisalak", jenis: "Desa", kecamatan_id: "kebasen", kecamatan_nama: "Kebasen", kode_kec: "33.02.05", lat: -7.53871, lng: 109.22985 },
    { id: "33.02.05.2005", kode_kd: "33.02.05.2005", nama: "Kaliwedi", jenis: "Desa", kecamatan_id: "kebasen", kecamatan_nama: "Kebasen", kode_kec: "33.02.05", lat: -7.55862, lng: 109.23132 },
    { id: "33.02.05.2003", kode_kd: "33.02.05.2003", nama: "Karangsari", jenis: "Desa", kecamatan_id: "kebasen", kecamatan_nama: "Kebasen", kode_kec: "33.02.05", lat: -7.56732, lng: 109.24519 },
    { id: "33.02.05.2009", kode_kd: "33.02.05.2009", nama: "Kebasen", jenis: "Desa", kecamatan_id: "kebasen", kecamatan_nama: "Kebasen", kode_kec: "33.02.05", lat: -7.53175, lng: 109.217 },
    { id: "33.02.05.2012", kode_kd: "33.02.05.2012", nama: "Mandirancan", jenis: "Desa", kecamatan_id: "kebasen", kecamatan_nama: "Kebasen", kode_kec: "33.02.05", lat: -7.50552, lng: 109.23169 },
    { id: "33.02.05.2004", kode_kd: "33.02.05.2004", nama: "Randegan", jenis: "Desa", kecamatan_id: "kebasen", kecamatan_nama: "Kebasen", kode_kec: "33.02.05", lat: -7.56709, lng: 109.23366 },
    { id: "33.02.05.2006", kode_kd: "33.02.05.2006", nama: "Sawangan", jenis: "Desa", kecamatan_id: "kebasen", kecamatan_nama: "Kebasen", kode_kec: "33.02.05", lat: -7.55194, lng: 109.22929 },
    { id: "33.02.05.2011", kode_kd: "33.02.05.2011", nama: "Tumiyang", jenis: "Desa", kecamatan_id: "kebasen", kecamatan_nama: "Kebasen", kode_kec: "33.02.05", lat: -7.50909, lng: 109.22077 },
    { id: "33.02.19.2007", kode_kd: "33.02.19.2007", nama: "Banjarsari Kidul", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.4471, lng: 109.32691 },
    { id: "33.02.19.2009", kode_kd: "33.02.19.2009", nama: "Jompo Kulon", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.43523, lng: 109.33165 },
    { id: "33.02.19.2001", kode_kd: "33.02.19.2001", nama: "Kalikidang", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.46753, lng: 109.27444 },
    { id: "33.02.19.2012", kode_kd: "33.02.19.2012", nama: "Karangduren", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.4435, lng: 109.30644 },
    { id: "33.02.19.2003", kode_kd: "33.02.19.2003", nama: "Karangkedawung", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.45425, lng: 109.2771 },
    { id: "33.02.19.2017", kode_kd: "33.02.19.2017", nama: "Karangnanas", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.45473, lng: 109.26168 },
    { id: "33.02.19.2018", kode_kd: "33.02.19.2018", nama: "Karangrau", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.45067, lng: 109.26143 },
    { id: "33.02.19.2014", kode_kd: "33.02.19.2014", nama: "Kedondong", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.44493, lng: 109.28671 },
    { id: "33.02.19.2006", kode_kd: "33.02.19.2006", nama: "Klahang", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.44201, lng: 109.31239 },
    { id: "33.02.19.2015", kode_kd: "33.02.19.2015", nama: "Pamijen", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.44042, lng: 109.2771 },
    { id: "33.02.19.2005", kode_kd: "33.02.19.2005", nama: "Sokaraja Kidul", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.46317, lng: 109.29989 },
    { id: "33.02.19.2016", kode_kd: "33.02.19.2016", nama: "Sokaraja Kulon", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.44735, lng: 109.28028 },
    { id: "33.02.19.2013", kode_kd: "33.02.19.2013", nama: "Sokaraja Lor", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.44723, lng: 109.29721 },
    { id: "33.02.19.2004", kode_kd: "33.02.19.2004", nama: "Sokaraja Tengah", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.46033, lng: 109.28495 },
    { id: "33.02.19.2008", kode_kd: "33.02.19.2008", nama: "Sokaraja Wetan", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.45536, lng: 109.30803 },
    { id: "33.02.19.2002", kode_kd: "33.02.19.2002", nama: "Wiradadi", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.46483, lng: 109.26584 },
    { id: "33.02.19.2011", kode_kd: "33.02.19.2011", nama: "Lemberang", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.43398, lng: 109.30983 },
    { id: "33.02.19.2010", kode_kd: "33.02.19.2010", nama: "Banjaranyar", jenis: "Desa", kecamatan_id: "sokaraja", kecamatan_nama: "Sokaraja", kode_kec: "33.02.19", lat: -7.43037, lng: 109.3208 },
    { id: "33.02.01.2004", kode_kd: "33.02.01.2004", nama: "Besuki", jenis: "Desa", kecamatan_id: "lumbir", kecamatan_nama: "Lumbir", kode_kec: "33.02.01", lat: -7.51232, lng: 108.99516 },
    { id: "33.02.01.2002", kode_kd: "33.02.01.2002", nama: "Canduk", jenis: "Desa", kecamatan_id: "lumbir", kecamatan_nama: "Lumbir", kode_kec: "33.02.01", lat: -7.48646, lng: 109.02028 },
    { id: "33.02.01.2006", kode_kd: "33.02.01.2006", nama: "Cidora", jenis: "Desa", kecamatan_id: "lumbir", kecamatan_nama: "Lumbir", kode_kec: "33.02.01", lat: -7.48988, lng: 108.97604 },
    { id: "33.02.01.2010", kode_kd: "33.02.01.2010", nama: "Cingebul", jenis: "Desa", kecamatan_id: "lumbir", kecamatan_nama: "Lumbir", kode_kec: "33.02.01", lat: -7.45654, lng: 108.91475 },
    { id: "33.02.01.2001", kode_kd: "33.02.01.2001", nama: "Cirahab", jenis: "Desa", kecamatan_id: "lumbir", kecamatan_nama: "Lumbir", kode_kec: "33.02.01", lat: -7.47968, lng: 109.03308 },
    { id: "33.02.01.2008", kode_kd: "33.02.01.2008", nama: "Dermaji", jenis: "Desa", kecamatan_id: "lumbir", kecamatan_nama: "Lumbir", kode_kec: "33.02.01", lat: -7.41068, lng: 108.95328 },
    { id: "33.02.01.2005", kode_kd: "33.02.01.2005", nama: "Karanggayam", jenis: "Desa", kecamatan_id: "lumbir", kecamatan_nama: "Lumbir", kode_kec: "33.02.01", lat: -7.47976, lng: 108.99432 },
    { id: "33.02.01.2009", kode_kd: "33.02.01.2009", nama: "Kedunggede", jenis: "Desa", kecamatan_id: "lumbir", kecamatan_nama: "Lumbir", kode_kec: "33.02.01", lat: -7.45058, lng: 108.94608 },
    { id: "33.02.01.2007", kode_kd: "33.02.01.2007", nama: "Lumbir", jenis: "Desa", kecamatan_id: "lumbir", kecamatan_nama: "Lumbir", kode_kec: "33.02.01", lat: -7.44852, lng: 108.96518 },
    { id: "33.02.01.2003", kode_kd: "33.02.01.2003", nama: "Parungkamal", jenis: "Desa", kecamatan_id: "lumbir", kecamatan_nama: "Lumbir", kode_kec: "33.02.01", lat: -7.50693, lng: 109.01481 },
    { id: "33.02.11.2001", kode_kd: "33.02.11.2001", nama: "Binangun", jenis: "Desa", kecamatan_id: "banyumas_kec", kecamatan_nama: "Banyumas", kode_kec: "33.02.11", lat: -7.53269, lng: 109.24719 },
    { id: "33.02.11.2006", kode_kd: "33.02.11.2006", nama: "Danaraja", jenis: "Desa", kecamatan_id: "banyumas_kec", kecamatan_nama: "Banyumas", kode_kec: "33.02.11", lat: -7.5293, lng: 109.30562 },
    { id: "33.02.11.2011", kode_kd: "33.02.11.2011", nama: "Dawuhan", jenis: "Desa", kecamatan_id: "banyumas_kec", kecamatan_nama: "Banyumas", kode_kec: "33.02.11", lat: -7.5205, lng: 109.26521 },
    { id: "33.02.11.2010", kode_kd: "33.02.11.2010", nama: "Kalisube", jenis: "Desa", kecamatan_id: "banyumas_kec", kecamatan_nama: "Banyumas", kode_kec: "33.02.11", lat: -7.51843, lng: 109.2786 },
    { id: "33.02.11.2004", kode_kd: "33.02.11.2004", nama: "Karangrau", jenis: "Desa", kecamatan_id: "banyumas_kec", kecamatan_nama: "Banyumas", kode_kec: "33.02.11", lat: -7.5563, lng: 109.28899 },
    { id: "33.02.11.2003", kode_kd: "33.02.11.2003", nama: "Kedunggede", jenis: "Desa", kecamatan_id: "banyumas_kec", kecamatan_nama: "Banyumas", kode_kec: "33.02.11", lat: -7.53273, lng: 109.28506 },
    { id: "33.02.11.2007", kode_kd: "33.02.11.2007", nama: "Kedunguter", jenis: "Desa", kecamatan_id: "banyumas_kec", kecamatan_nama: "Banyumas", kode_kec: "33.02.11", lat: -7.5186, lng: 109.2983 },
    { id: "33.02.11.2005", kode_kd: "33.02.11.2005", nama: "Kejawar", jenis: "Desa", kecamatan_id: "banyumas_kec", kecamatan_nama: "Banyumas", kode_kec: "33.02.11", lat: -7.53759, lng: 109.29855 },
    { id: "33.02.11.2012", kode_kd: "33.02.11.2012", nama: "Papringan", jenis: "Desa", kecamatan_id: "banyumas_kec", kecamatan_nama: "Banyumas", kode_kec: "33.02.11", lat: -7.50832, lng: 109.24436 },
    { id: "33.02.11.2002", kode_kd: "33.02.11.2002", nama: "Pasinggangan", jenis: "Desa", kecamatan_id: "banyumas_kec", kecamatan_nama: "Banyumas", kode_kec: "33.02.11", lat: -7.53506, lng: 109.26867 },
    { id: "33.02.11.2009", kode_kd: "33.02.11.2009", nama: "Pekunden", jenis: "Desa", kecamatan_id: "banyumas_kec", kecamatan_nama: "Banyumas", kode_kec: "33.02.11", lat: -7.51965, lng: 109.28629 },
    { id: "33.02.11.2008", kode_kd: "33.02.11.2008", nama: "Sudagaran", jenis: "Desa", kecamatan_id: "banyumas_kec", kecamatan_nama: "Banyumas", kode_kec: "33.02.11", lat: -7.51879, lng: 109.29354 },
    { id: "33.02.16.2008", kode_kd: "33.02.16.2008", nama: "Banjaranyar", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.36731, lng: 109.07731 },
    { id: "33.02.16.2002", kode_kd: "33.02.16.2002", nama: "Candinegara", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.38806, lng: 109.09503 },
    { id: "33.02.16.2005", kode_kd: "33.02.16.2005", nama: "Cibangkong", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.39225, lng: 109.04527 },
    { id: "33.02.16.2004", kode_kd: "33.02.16.2004", nama: "Cikawung", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.38221, lng: 109.07222 },
    { id: "33.02.16.2001", kode_kd: "33.02.16.2001", nama: "Cikembulan", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.38825, lng: 109.10276 },
    { id: "33.02.16.2012", kode_kd: "33.02.16.2012", nama: "Glempang", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.33338, lng: 109.10412 },
    { id: "33.02.16.2003", kode_kd: "33.02.16.2003", nama: "Karangklesem", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.37496, lng: 109.08662 },
    { id: "33.02.16.2016", kode_kd: "33.02.16.2016", nama: "Krajan", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.33165, lng: 109.08184 },
    { id: "33.02.16.2015", kode_kd: "33.02.16.2015", nama: "Kranggan", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.33807, lng: 109.07392 },
    { id: "33.02.16.2010", kode_kd: "33.02.16.2010", nama: "Pasiraman Kidul", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.36407, lng: 109.08827 },
    { id: "33.02.16.2009", kode_kd: "33.02.16.2009", nama: "Pasiraman Lor", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.36607, lng: 109.08578 },
    { id: "33.02.16.2013", kode_kd: "33.02.16.2013", nama: "Pekuncen", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.33453, lng: 109.09013 },
    { id: "33.02.16.2006", kode_kd: "33.02.16.2006", nama: "Petahunan", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.37032, lng: 109.03596 },
    { id: "33.02.16.2007", kode_kd: "33.02.16.2007", nama: "Semedo", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.3621, lng: 109.04874 },
    { id: "33.02.16.2011", kode_kd: "33.02.16.2011", nama: "Tumiyang", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.34397, lng: 109.10831 },
    { id: "33.02.16.2014", kode_kd: "33.02.16.2014", nama: "Karangkemiri", jenis: "Desa", kecamatan_id: "pekuncen", kecamatan_nama: "Pekuncen", kode_kec: "33.02.16", lat: -7.34631, lng: 109.0614 },
    { id: "33.02.18.2012", kode_kd: "33.02.18.2012", nama: "Babakan", jenis: "Desa", kecamatan_id: "karanglewas", kecamatan_nama: "Karanglewas", kode_kec: "33.02.18", lat: -7.38338, lng: 109.18244 },
    { id: "33.02.18.2009", kode_kd: "33.02.18.2009", nama: "Jipang", jenis: "Desa", kecamatan_id: "karanglewas", kecamatan_nama: "Karanglewas", kode_kec: "33.02.18", lat: -7.40099, lng: 109.19192 },
    { id: "33.02.18.2010", kode_kd: "33.02.18.2010", nama: "Karanggude", jenis: "Desa", kecamatan_id: "karanglewas", kecamatan_nama: "Karanglewas", kode_kec: "33.02.18", lat: -7.40984, lng: 109.18519 },
    { id: "33.02.18.2005", kode_kd: "33.02.18.2005", nama: "Karangkemiri", jenis: "Desa", kecamatan_id: "karanglewas", kecamatan_nama: "Karanglewas", kode_kec: "33.02.18", lat: -7.41716, lng: 109.18159 },
    { id: "33.02.18.2004", kode_kd: "33.02.18.2004", nama: "Karanglewas Kidul", jenis: "Desa", kecamatan_id: "karanglewas", kecamatan_nama: "Karanglewas", kode_kec: "33.02.18", lat: -7.42775, lng: 109.2011 },
    { id: "33.02.18.2001", kode_kd: "33.02.18.2001", nama: "Kediri", jenis: "Desa", kecamatan_id: "karanglewas", kecamatan_nama: "Karanglewas", kode_kec: "33.02.18", lat: -7.45063, lng: 109.19597 },
    { id: "33.02.18.2002", kode_kd: "33.02.18.2002", nama: "Pangebatan", jenis: "Desa", kecamatan_id: "karanglewas", kecamatan_nama: "Karanglewas", kode_kec: "33.02.18", lat: -7.43705, lng: 109.20855 },
    { id: "33.02.18.2008", kode_kd: "33.02.18.2008", nama: "Pasir Kulon", jenis: "Desa", kecamatan_id: "karanglewas", kecamatan_nama: "Karanglewas", kode_kec: "33.02.18", lat: -7.41263, lng: 109.19793 },
    { id: "33.02.18.2007", kode_kd: "33.02.18.2007", nama: "Pasir Lor", jenis: "Desa", kecamatan_id: "karanglewas", kecamatan_nama: "Karanglewas", kode_kec: "33.02.18", lat: -7.40774, lng: 109.19968 },
    { id: "33.02.18.2006", kode_kd: "33.02.18.2006", nama: "Pasir Wetan", jenis: "Desa", kecamatan_id: "karanglewas", kecamatan_nama: "Karanglewas", kode_kec: "33.02.18", lat: -7.41022, lng: 109.20158 },
    { id: "33.02.18.2011", kode_kd: "33.02.18.2011", nama: "Singasari", jenis: "Desa", kecamatan_id: "karanglewas", kecamatan_nama: "Karanglewas", kode_kec: "33.02.18", lat: -7.3938, lng: 109.17586 },
    { id: "33.02.18.2013", kode_kd: "33.02.18.2013", nama: "Sunyalangu", jenis: "Desa", kecamatan_id: "karanglewas", kecamatan_nama: "Karanglewas", kode_kec: "33.02.18", lat: -7.34564, lng: 109.17562 },
    { id: "33.02.18.2003", kode_kd: "33.02.18.2003", nama: "Tamansari", jenis: "Desa", kecamatan_id: "karanglewas", kecamatan_nama: "Karanglewas", kode_kec: "33.02.18", lat: -7.43883, lng: 109.18737 },
    { id: "33.02.10.2007", kode_kd: "33.02.10.2007", nama: "Kalibagor", jenis: "Desa", kecamatan_id: "kalibagor", kecamatan_nama: "Kalibagor", kode_kec: "33.02.10", lat: -7.47515, lng: 109.29834 },
    { id: "33.02.10.2010", kode_kd: "33.02.10.2010", nama: "Kalicupak Kidul", jenis: "Desa", kecamatan_id: "kalibagor", kecamatan_nama: "Kalibagor", kode_kec: "33.02.10", lat: -7.45994, lng: 109.33094 },
    { id: "33.02.10.2011", kode_kd: "33.02.10.2011", nama: "Kalicupak Lor", jenis: "Desa", kecamatan_id: "kalibagor", kecamatan_nama: "Kalibagor", kode_kec: "33.02.10", lat: -7.4558, lng: 109.32752 },
    { id: "33.02.10.2003", kode_kd: "33.02.10.2003", nama: "Kaliori", jenis: "Desa", kecamatan_id: "kalibagor", kecamatan_nama: "Kalibagor", kode_kec: "33.02.10", lat: -7.50063, lng: 109.28803 },
    { id: "33.02.10.2006", kode_kd: "33.02.10.2006", nama: "Karangdadap", jenis: "Desa", kecamatan_id: "kalibagor", kecamatan_nama: "Kalibagor", kode_kec: "33.02.10", lat: -7.4767, lng: 109.28936 },
    { id: "33.02.10.2008", kode_kd: "33.02.10.2008", nama: "Pajerukan", jenis: "Desa", kecamatan_id: "kalibagor", kecamatan_nama: "Kalibagor", kode_kec: "33.02.10", lat: -7.47684, lng: 109.30848 },
    { id: "33.02.10.2005", kode_kd: "33.02.10.2005", nama: "Pekaja", jenis: "Desa", kecamatan_id: "kalibagor", kecamatan_nama: "Kalibagor", kode_kec: "33.02.10", lat: -7.47341, lng: 109.27699 },
    { id: "33.02.10.2009", kode_kd: "33.02.10.2009", nama: "Petir", jenis: "Desa", kecamatan_id: "kalibagor", kecamatan_nama: "Kalibagor", kode_kec: "33.02.10", lat: -7.4672, lng: 109.31751 },
    { id: "33.02.10.2001", kode_kd: "33.02.10.2001", nama: "Srowot", jenis: "Desa", kecamatan_id: "kalibagor", kecamatan_nama: "Kalibagor", kode_kec: "33.02.10", lat: -7.50564, lng: 109.32003 },
    { id: "33.02.10.2002", kode_kd: "33.02.10.2002", nama: "Suro", jenis: "Desa", kecamatan_id: "kalibagor", kecamatan_nama: "Kalibagor", kode_kec: "33.02.10", lat: -7.49119, lng: 109.32063 },
    { id: "33.02.10.2004", kode_kd: "33.02.10.2004", nama: "Wlahar Wetan", jenis: "Desa", kecamatan_id: "kalibagor", kecamatan_nama: "Kalibagor", kode_kec: "33.02.10", lat: -7.50015, lng: 109.27178 },
    { id: "33.02.10.2012", kode_kd: "33.02.10.2012", nama: "Kalisogra Wetan", jenis: "Desa", kecamatan_id: "kalibagor", kecamatan_nama: "Kalibagor", kode_kec: "33.02.10", lat: -7.45177, lng: 109.32446 },
    { id: "33.02.23.2009", kode_kd: "33.02.23.2009", nama: "Baseh", jenis: "Desa", kecamatan_id: "kedungbanteng", kecamatan_nama: "Kedungbanteng", kode_kec: "33.02.23", lat: -7.34174, lng: 109.18356 },
    { id: "33.02.23.2004", kode_kd: "33.02.23.2004", nama: "Beji", jenis: "Desa", kecamatan_id: "kedungbanteng", kecamatan_nama: "Kedungbanteng", kode_kec: "33.02.23", lat: -7.38829, lng: 109.21996 },
    { id: "33.02.23.2008", kode_kd: "33.02.23.2008", nama: "Dawuhan Kulon", jenis: "Desa", kecamatan_id: "kedungbanteng", kecamatan_nama: "Kedungbanteng", kode_kec: "33.02.23", lat: -7.38102, lng: 109.19037 },
    { id: "33.02.23.2007", kode_kd: "33.02.23.2007", nama: "Dawuhan Wetan", jenis: "Desa", kecamatan_id: "kedungbanteng", kecamatan_nama: "Kedungbanteng", kode_kec: "33.02.23", lat: -7.3755, lng: 109.1985 },
    { id: "33.02.23.2012", kode_kd: "33.02.23.2012", nama: "Kalikesur", jenis: "Desa", kecamatan_id: "kedungbanteng", kecamatan_nama: "Kedungbanteng", kode_kec: "33.02.23", lat: -7.35321, lng: 109.20745 },
    { id: "33.02.23.2010", kode_kd: "33.02.23.2010", nama: "Kalisalak", jenis: "Desa", kecamatan_id: "kedungbanteng", kecamatan_nama: "Kedungbanteng", kode_kec: "33.02.23", lat: -7.31149, lng: 109.18785 },
    { id: "33.02.23.2005", kode_kd: "33.02.23.2005", nama: "Karangnangka", jenis: "Desa", kecamatan_id: "kedungbanteng", kecamatan_nama: "Kedungbanteng", kode_kec: "33.02.23", lat: -7.37598, lng: 109.21817 },
    { id: "33.02.23.2001", kode_kd: "33.02.23.2001", nama: "Karangsalam Kidul", jenis: "Desa", kecamatan_id: "kedungbanteng", kecamatan_nama: "Kedungbanteng", kode_kec: "33.02.23", lat: -7.40319, lng: 109.21425 },
    { id: "33.02.23.2002", kode_kd: "33.02.23.2002", nama: "Kebocoran", jenis: "Desa", kecamatan_id: "kedungbanteng", kecamatan_nama: "Kedungbanteng", kode_kec: "33.02.23", lat: -7.39395, lng: 109.2089 },
    { id: "33.02.23.2003", kode_kd: "33.02.23.2003", nama: "Kedungbanteng", jenis: "Desa", kecamatan_id: "kedungbanteng", kecamatan_nama: "Kedungbanteng", kode_kec: "33.02.23", lat: -7.39414, lng: 109.20059 },
    { id: "33.02.23.2006", kode_kd: "33.02.23.2006", nama: "Keniten", jenis: "Desa", kecamatan_id: "kedungbanteng", kecamatan_nama: "Kedungbanteng", kode_kec: "33.02.23", lat: -7.37492, lng: 109.20752 },
    { id: "33.02.23.2013", kode_kd: "33.02.23.2013", nama: "Kutaliman", jenis: "Desa", kecamatan_id: "kedungbanteng", kecamatan_nama: "Kedungbanteng", kode_kec: "33.02.23", lat: -7.35388, lng: 109.21876 },
    { id: "33.02.23.2014", kode_kd: "33.02.23.2014", nama: "Melung", jenis: "Desa", kecamatan_id: "kedungbanteng", kecamatan_nama: "Kedungbanteng", kode_kec: "33.02.23", lat: -7.30403, lng: 109.20661 },
    { id: "33.02.23.2011", kode_kd: "33.02.23.2011", nama: "Windujaya", jenis: "Desa", kecamatan_id: "kedungbanteng", kecamatan_nama: "Kedungbanteng", kode_kec: "33.02.23", lat: -7.34115, lng: 109.19954 },
    { id: "33.02.08.2007", kode_kd: "33.02.08.2007", nama: "Buniayu", jenis: "Desa", kecamatan_id: "tambak", kecamatan_nama: "Tambak", kode_kec: "33.02.08", lat: -7.62233, lng: 109.43892 },
    { id: "33.02.08.2005", kode_kd: "33.02.08.2005", nama: "Gebangsari", jenis: "Desa", kecamatan_id: "tambak", kecamatan_nama: "Tambak", kode_kec: "33.02.08", lat: -7.64398, lng: 109.40504 },
    { id: "33.02.08.2003", kode_kd: "33.02.08.2003", nama: "Gumelar Kidul", jenis: "Desa", kecamatan_id: "tambak", kecamatan_nama: "Tambak", kode_kec: "33.02.08", lat: -7.61715, lng: 109.39024 },
    { id: "33.02.08.2002", kode_kd: "33.02.08.2002", nama: "Gumelar Lor", jenis: "Desa", kecamatan_id: "tambak", kecamatan_nama: "Tambak", kode_kec: "33.02.08", lat: -7.60692, lng: 109.38491 },
    { id: "33.02.08.2010", kode_kd: "33.02.08.2010", nama: "Kamulyan", jenis: "Desa", kecamatan_id: "tambak", kecamatan_nama: "Tambak", kode_kec: "33.02.08", lat: -7.60817, lng: 109.40362 },
    { id: "33.02.08.2004", kode_kd: "33.02.08.2004", nama: "Karangpetir", jenis: "Desa", kecamatan_id: "tambak", kecamatan_nama: "Tambak", kode_kec: "33.02.08", lat: -7.63006, lng: 109.39667 },
    { id: "33.02.08.2009", kode_kd: "33.02.08.2009", nama: "Karangpucung", jenis: "Desa", kecamatan_id: "tambak", kecamatan_nama: "Tambak", kode_kec: "33.02.08", lat: -7.62236, lng: 109.40649 },
    { id: "33.02.08.2008", kode_kd: "33.02.08.2008", nama: "Pesantren", jenis: "Desa", kecamatan_id: "tambak", kecamatan_nama: "Tambak", kode_kec: "33.02.08", lat: -7.61524, lng: 109.42147 },
    { id: "33.02.08.2001", kode_kd: "33.02.08.2001", nama: "Plangkapan", jenis: "Desa", kecamatan_id: "tambak", kecamatan_nama: "Tambak", kode_kec: "33.02.08", lat: -7.63819, lng: 109.38469 },
    { id: "33.02.08.2006", kode_kd: "33.02.08.2006", nama: "Prembun", jenis: "Desa", kecamatan_id: "tambak", kecamatan_nama: "Tambak", kode_kec: "33.02.08", lat: -7.63672, lng: 109.41996 },
    { id: "33.02.08.2011", kode_kd: "33.02.08.2011", nama: "Purwodadi", jenis: "Desa", kecamatan_id: "tambak", kecamatan_nama: "Tambak", kode_kec: "33.02.08", lat: -7.60467, lng: 109.42391 },
    { id: "33.02.08.2012", kode_kd: "33.02.08.2012", nama: "Watuagung", jenis: "Desa", kecamatan_id: "tambak", kecamatan_nama: "Tambak", kode_kec: "33.02.08", lat: -7.567, lng: 109.41401 },
    { id: "33.02.12.2011", kode_kd: "33.02.12.2011", nama: "Karanganyar", jenis: "Desa", kecamatan_id: "patikraja", kecamatan_nama: "Patikraja", kode_kec: "33.02.12", lat: -7.45643, lng: 109.20296 },
    { id: "33.02.12.2006", kode_kd: "33.02.12.2006", nama: "Karangendep", jenis: "Desa", kecamatan_id: "patikraja", kecamatan_nama: "Patikraja", kode_kec: "33.02.12", lat: -7.48008, lng: 109.18835 },
    { id: "33.02.12.2009", kode_kd: "33.02.12.2009", nama: "Kedungrandu", jenis: "Desa", kecamatan_id: "patikraja", kecamatan_nama: "Patikraja", kode_kec: "33.02.12", lat: -7.47353, lng: 109.22618 },
    { id: "33.02.12.2013", kode_kd: "33.02.12.2013", nama: "Kedungwringin", jenis: "Desa", kecamatan_id: "patikraja", kecamatan_nama: "Patikraja", kode_kec: "33.02.12", lat: -7.44751, lng: 109.21697 },
    { id: "33.02.12.2008", kode_kd: "33.02.12.2008", nama: "Kedungwuluh Kidul", jenis: "Desa", kecamatan_id: "patikraja", kecamatan_nama: "Patikraja", kode_kec: "33.02.12", lat: -7.47243, lng: 109.20112 },
    { id: "33.02.12.2010", kode_kd: "33.02.12.2010", nama: "Kedungwuluh Lor", jenis: "Desa", kecamatan_id: "patikraja", kecamatan_nama: "Patikraja", kode_kec: "33.02.12", lat: -7.46221, lng: 109.19603 },
    { id: "33.02.12.2005", kode_kd: "33.02.12.2005", nama: "Notog", jenis: "Desa", kecamatan_id: "patikraja", kecamatan_nama: "Patikraja", kode_kec: "33.02.12", lat: -7.48819, lng: 109.20158 },
    { id: "33.02.12.2004", kode_kd: "33.02.12.2004", nama: "Patikraja", jenis: "Desa", kecamatan_id: "patikraja", kecamatan_nama: "Patikraja", kode_kec: "33.02.12", lat: -7.48671, lng: 109.22761 },
    { id: "33.02.12.2003", kode_kd: "33.02.12.2003", nama: "Pegalongan", jenis: "Desa", kecamatan_id: "patikraja", kecamatan_nama: "Patikraja", kode_kec: "33.02.12", lat: -7.48497, lng: 109.23775 },
    { id: "33.02.12.2007", kode_kd: "33.02.12.2007", nama: "Sawangan Wetan", jenis: "Desa", kecamatan_id: "patikraja", kecamatan_nama: "Patikraja", kode_kec: "33.02.12", lat: -7.46988, lng: 109.17716 },
    { id: "33.02.12.2012", kode_kd: "33.02.12.2012", nama: "Sidabowa", jenis: "Desa", kecamatan_id: "patikraja", kecamatan_nama: "Patikraja", kode_kec: "33.02.12", lat: -7.45994, lng: 109.22317 },
    { id: "33.02.12.2002", kode_kd: "33.02.12.2002", nama: "Sokawera", jenis: "Desa", kecamatan_id: "patikraja", kecamatan_nama: "Patikraja", kode_kec: "33.02.12", lat: -7.48685, lng: 109.25328 },
    { id: "33.02.12.2001", kode_kd: "33.02.12.2001", nama: "Wlahar Kulon", jenis: "Desa", kecamatan_id: "patikraja", kecamatan_nama: "Patikraja", kode_kec: "33.02.12", lat: -7.49251, lng: 109.26341 },
    { id: "33.02.20.2014", kode_kd: "33.02.20.2014", nama: "Bantarwuni", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.39496, lng: 109.27205 },
    { id: "33.02.20.2010", kode_kd: "33.02.20.2010", nama: "Bojongsari", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.41885, lng: 109.28355 },
    { id: "33.02.20.2012", kode_kd: "33.02.20.2012", nama: "Dukuhwaluh", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.40931, lng: 109.26797 },
    { id: "33.02.20.2004", kode_kd: "33.02.20.2004", nama: "Karang Tengah", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.4187, lng: 109.30547 },
    { id: "33.02.20.2015", kode_kd: "33.02.20.2015", nama: "Karangsari", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.40336, lng: 109.28003 },
    { id: "33.02.20.2011", kode_kd: "33.02.20.2011", nama: "Karangsoka", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.40559, lng: 109.27806 },
    { id: "33.02.20.2009", kode_kd: "33.02.20.2009", nama: "Kembaran", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.41143, lng: 109.29006 },
    { id: "33.02.20.2001", kode_kd: "33.02.20.2001", nama: "Ledug", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.42905, lng: 109.27484 },
    { id: "33.02.20.2005", kode_kd: "33.02.20.2005", nama: "Kramat", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.41679, lng: 109.31502 },
    { id: "33.02.20.2016", kode_kd: "33.02.20.2016", nama: "Linggasari", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.39323, lng: 109.29242 },
    { id: "33.02.20.2002", kode_kd: "33.02.20.2002", nama: "Pliken", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.43355, lng: 109.29065 },
    { id: "33.02.20.2008", kode_kd: "33.02.20.2008", nama: "Purbadana", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.40537, lng: 109.2924 },
    { id: "33.02.20.2003", kode_kd: "33.02.20.2003", nama: "Purwodadi", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.41773, lng: 109.29786 },
    { id: "33.02.20.2007", kode_kd: "33.02.20.2007", nama: "Sambeng Kulon", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.40574, lng: 109.3024 },
    { id: "33.02.20.2013", kode_kd: "33.02.20.2013", nama: "Tambaksari Kidul", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.39937, lng: 109.26211 },
    { id: "33.02.20.2006", kode_kd: "33.02.20.2006", nama: "Sambeng Wetan", jenis: "Desa", kecamatan_id: "kembaran", kecamatan_nama: "Kembaran", kode_kec: "33.02.20", lat: -7.4016, lng: 109.30822 },
    { id: "33.02.09.2007", kode_kd: "33.02.09.2007", nama: "Kanding", jenis: "Desa", kecamatan_id: "somagede", kecamatan_nama: "Somagede", kode_kec: "33.02.09", lat: -7.5183, lng: 109.34648 },
    { id: "33.02.09.2005", kode_kd: "33.02.09.2005", nama: "Kemawi", jenis: "Desa", kecamatan_id: "somagede", kecamatan_nama: "Somagede", kode_kec: "33.02.09", lat: -7.53669, lng: 109.37347 },
    { id: "33.02.09.2004", kode_kd: "33.02.09.2004", nama: "Klinting", jenis: "Desa", kecamatan_id: "somagede", kecamatan_nama: "Somagede", kode_kec: "33.02.09", lat: -7.53965, lng: 109.33869 },
    { id: "33.02.09.2006", kode_kd: "33.02.09.2006", nama: "Piasa Kulon", jenis: "Desa", kecamatan_id: "somagede", kecamatan_nama: "Somagede", kode_kec: "33.02.09", lat: -7.51282, lng: 109.36058 },
    { id: "33.02.09.2009", kode_kd: "33.02.09.2009", nama: "Plana", jenis: "Desa", kecamatan_id: "somagede", kecamatan_nama: "Somagede", kode_kec: "33.02.09", lat: -7.48748, lng: 109.35269 },
    { id: "33.02.09.2002", kode_kd: "33.02.09.2002", nama: "Sokawera", jenis: "Desa", kecamatan_id: "somagede", kecamatan_nama: "Somagede", kode_kec: "33.02.09", lat: -7.52712, lng: 109.31477 },
    { id: "33.02.09.2003", kode_kd: "33.02.09.2003", nama: "Somagede", jenis: "Desa", kecamatan_id: "somagede", kecamatan_nama: "Somagede", kode_kec: "33.02.09", lat: -7.52433, lng: 109.33282 },
    { id: "33.02.09.2008", kode_kd: "33.02.09.2008", nama: "Somakaton", jenis: "Desa", kecamatan_id: "somagede", kecamatan_nama: "Somagede", kode_kec: "33.02.09", lat: -7.50037, lng: 109.34476 },
    { id: "33.02.09.2001", kode_kd: "33.02.09.2001", nama: "Tanggeran", jenis: "Desa", kecamatan_id: "somagede", kecamatan_nama: "Somagede", kode_kec: "33.02.09", lat: -7.5471, lng: 109.32144 },
    { id: "33.02.22.2007", kode_kd: "33.02.22.2007", nama: "Karang Tengah", jenis: "Desa", kecamatan_id: "baturraden", kecamatan_nama: "Baturraden", kode_kec: "33.02.22", lat: -7.34281, lng: 109.2255 },
    { id: "33.02.22.2011", kode_kd: "33.02.22.2011", nama: "Karangmangu", jenis: "Desa", kecamatan_id: "baturraden", kecamatan_nama: "Baturraden", kode_kec: "33.02.22", lat: -7.31161, lng: 109.22532 },
    { id: "33.02.22.2009", kode_kd: "33.02.22.2009", nama: "Karangsalam Lor", jenis: "Desa", kecamatan_id: "baturraden", kecamatan_nama: "Baturraden", kode_kec: "33.02.22", lat: -7.29822, lng: 109.23637 },
    { id: "33.02.22.2006", kode_kd: "33.02.22.2006", nama: "Kebumen", jenis: "Desa", kecamatan_id: "baturraden", kecamatan_nama: "Baturraden", kode_kec: "33.02.22", lat: -7.36695, lng: 109.22585 },
    { id: "33.02.22.2008", kode_kd: "33.02.22.2008", nama: "Kemutug Kidul", jenis: "Desa", kecamatan_id: "baturraden", kecamatan_nama: "Baturraden", kode_kec: "33.02.22", lat: -7.34454, lng: 109.23961 },
    { id: "33.02.22.2010", kode_kd: "33.02.22.2010", nama: "Kemutug Lor", jenis: "Desa", kecamatan_id: "baturraden", kecamatan_nama: "Baturraden", kode_kec: "33.02.22", lat: -7.30169, lng: 109.2293 },
    { id: "33.02.22.2002", kode_kd: "33.02.22.2002", nama: "Kutasari", jenis: "Desa", kecamatan_id: "baturraden", kecamatan_nama: "Baturraden", kode_kec: "33.02.22", lat: -7.38456, lng: 109.23249 },
    { id: "33.02.22.2004", kode_kd: "33.02.22.2004", nama: "Pamijen", jenis: "Desa", kecamatan_id: "baturraden", kecamatan_nama: "Baturraden", kode_kec: "33.02.22", lat: -7.37391, lng: 109.23167 },
    { id: "33.02.22.2003", kode_kd: "33.02.22.2003", nama: "Pandak", jenis: "Desa", kecamatan_id: "baturraden", kecamatan_nama: "Baturraden", kode_kec: "33.02.22", lat: -7.37703, lng: 109.24113 },
    { id: "33.02.22.2001", kode_kd: "33.02.22.2001", nama: "Purwosari", jenis: "Desa", kecamatan_id: "baturraden", kecamatan_nama: "Baturraden", kode_kec: "33.02.22", lat: -7.39227, lng: 109.2306 },
    { id: "33.02.22.2005", kode_kd: "33.02.22.2005", nama: "Rempoah", jenis: "Desa", kecamatan_id: "baturraden", kecamatan_nama: "Baturraden", kode_kec: "33.02.22", lat: -7.36704, lng: 109.2376 },
    { id: "33.02.22.2012", kode_kd: "33.02.22.2012", nama: "Ketenger", jenis: "Desa", kecamatan_id: "baturraden", kecamatan_nama: "Baturraden", kode_kec: "33.02.22", lat: -7.29272, lng: 109.21194 },
    { id: "33.02.13.2001", kode_kd: "33.02.13.2001", nama: "Gerduren", jenis: "Desa", kecamatan_id: "purwojati", kecamatan_nama: "Purwojati", kode_kec: "33.02.13", lat: -7.50782, lng: 109.09094 },
    { id: "33.02.13.2008", kode_kd: "33.02.13.2008", nama: "Kaliputih", jenis: "Desa", kecamatan_id: "purwojati", kecamatan_nama: "Purwojati", kode_kec: "33.02.13", lat: -7.46583, lng: 109.14167 },
    { id: "33.02.13.2010", kode_kd: "33.02.13.2010", nama: "Kalitapen", jenis: "Desa", kecamatan_id: "purwojati", kecamatan_nama: "Purwojati", kode_kec: "33.02.13", lat: -7.46164, lng: 109.10531 },
    { id: "33.02.13.2003", kode_kd: "33.02.13.2003", nama: "Kaliurip", jenis: "Desa", kecamatan_id: "purwojati", kecamatan_nama: "Purwojati", kode_kec: "33.02.13", lat: -7.47886, lng: 109.08628 },
    { id: "33.02.13.2009", kode_kd: "33.02.13.2009", nama: "Kaliwangi", jenis: "Desa", kecamatan_id: "purwojati", kecamatan_nama: "Purwojati", kode_kec: "33.02.13", lat: -7.47088, lng: 109.10353 },
    { id: "33.02.13.2007", kode_kd: "33.02.13.2007", nama: "Karangmangu", jenis: "Desa", kecamatan_id: "purwojati", kecamatan_nama: "Purwojati", kode_kec: "33.02.13", lat: -7.4774, lng: 109.14485 },
    { id: "33.02.13.2002", kode_kd: "33.02.13.2002", nama: "Karangtalun Kidul", jenis: "Desa", kecamatan_id: "purwojati", kecamatan_nama: "Purwojati", kode_kec: "33.02.13", lat: -7.49247, lng: 109.09979 },
    { id: "33.02.13.2004", kode_kd: "33.02.13.2004", nama: "Karangtalun Lor", jenis: "Desa", kecamatan_id: "purwojati", kecamatan_nama: "Purwojati", kode_kec: "33.02.13", lat: -7.48274, lng: 109.11002 },
    { id: "33.02.13.2006", kode_kd: "33.02.13.2006", nama: "Klapasawit", jenis: "Desa", kecamatan_id: "purwojati", kecamatan_nama: "Purwojati", kode_kec: "33.02.13", lat: -7.47874, lng: 109.12205 },
    { id: "33.02.13.2005", kode_kd: "33.02.13.2005", nama: "Purwojati", jenis: "Desa", kecamatan_id: "purwojati", kecamatan_nama: "Purwojati", kode_kec: "33.02.13", lat: -7.49714, lng: 109.11696 },
    { id: "33.02.15.2003", kode_kd: "33.02.15.2003", nama: "Cihonje", jenis: "Desa", kecamatan_id: "gumelar", kecamatan_nama: "Gumelar", kode_kec: "33.02.15", lat: -7.39927, lng: 108.99349 },
    { id: "33.02.15.2007", kode_kd: "33.02.15.2007", nama: "Cilangkap", jenis: "Desa", kecamatan_id: "gumelar", kecamatan_nama: "Gumelar", kode_kec: "33.02.15", lat: -7.39383, lng: 108.97241 },
    { id: "33.02.15.2004", kode_kd: "33.02.15.2004", nama: "Gancang", jenis: "Desa", kecamatan_id: "gumelar", kecamatan_nama: "Gumelar", kode_kec: "33.02.15", lat: -7.4016, lng: 109.01856 },
    { id: "33.02.15.2006", kode_kd: "33.02.15.2006", nama: "Gumelar", jenis: "Desa", kecamatan_id: "gumelar", kecamatan_nama: "Gumelar", kode_kec: "33.02.15", lat: -7.36977, lng: 108.98879 },
    { id: "33.02.15.2001", kode_kd: "33.02.15.2001", nama: "Karangkemojing", jenis: "Desa", kecamatan_id: "gumelar", kecamatan_nama: "Gumelar", kode_kec: "33.02.15", lat: -7.44202, lng: 109.00878 },
    { id: "33.02.15.2005", kode_kd: "33.02.15.2005", nama: "Kedungurang", jenis: "Desa", kecamatan_id: "gumelar", kecamatan_nama: "Gumelar", kode_kec: "33.02.15", lat: -7.38335, lng: 109.02575 },
    { id: "33.02.15.2002", kode_kd: "33.02.15.2002", nama: "Paningkaban", jenis: "Desa", kecamatan_id: "gumelar", kecamatan_nama: "Gumelar", kode_kec: "33.02.15", lat: -7.42391, lng: 108.9991 },
    { id: "33.02.15.2009", kode_kd: "33.02.15.2009", nama: "Samudra", jenis: "Desa", kecamatan_id: "gumelar", kecamatan_nama: "Gumelar", kode_kec: "33.02.15", lat: -7.34397, lng: 109.01123 },
    { id: "33.02.15.2010", kode_kd: "33.02.15.2010", nama: "Samudra Kulon", jenis: "Desa", kecamatan_id: "gumelar", kecamatan_nama: "Gumelar", kode_kec: "33.02.15", lat: -7.34706, lng: 108.98947 },
    { id: "33.02.15.2008", kode_kd: "33.02.15.2008", nama: "Tlaga", jenis: "Desa", kecamatan_id: "gumelar", kecamatan_nama: "Gumelar", kode_kec: "33.02.15", lat: -7.35641, lng: 108.96551 },
    { id: "33.02.24.1003", kode_kd: "33.02.24.1003", nama: "Berkoh", jenis: "Kelurahan", kecamatan_id: "pwt_selatan", kecamatan_nama: "Purwokerto Selatan", kode_kec: "33.02.24", lat: -7.44243, lng: 109.26283 },
    { id: "33.02.24.1001", kode_kd: "33.02.24.1001", nama: "Karangklesem", jenis: "Kelurahan", kecamatan_id: "pwt_selatan", kecamatan_nama: "Purwokerto Selatan", kode_kec: "33.02.24", lat: -7.45473, lng: 109.23992 },
    { id: "33.02.24.1006", kode_kd: "33.02.24.1006", nama: "Karangpucung", jenis: "Kelurahan", kecamatan_id: "pwt_selatan", kecamatan_nama: "Purwokerto Selatan", kode_kec: "33.02.24", lat: -7.44488, lng: 109.23266 },
    { id: "33.02.24.1004", kode_kd: "33.02.24.1004", nama: "Purwokerto Kidul", jenis: "Kelurahan", kecamatan_id: "pwt_selatan", kecamatan_nama: "Purwokerto Selatan", kode_kec: "33.02.24", lat: -7.43338, lng: 109.25362 },
    { id: "33.02.24.1005", kode_kd: "33.02.24.1005", nama: "Purwokerto Kulon", jenis: "Kelurahan", kecamatan_id: "pwt_selatan", kecamatan_nama: "Purwokerto Selatan", kode_kec: "33.02.24", lat: -7.43178, lng: 109.24451 },
    { id: "33.02.24.1007", kode_kd: "33.02.24.1007", nama: "Tanjung", jenis: "Kelurahan", kecamatan_id: "pwt_selatan", kecamatan_nama: "Purwokerto Selatan", kode_kec: "33.02.24", lat: -7.44092, lng: 109.22895 },
    { id: "33.02.24.1002", kode_kd: "33.02.24.1002", nama: "Teluk", jenis: "Kelurahan", kecamatan_id: "pwt_selatan", kecamatan_nama: "Purwokerto Selatan", kode_kec: "33.02.24", lat: -7.45584, lng: 109.25145 },
    { id: "33.02.27.1002", kode_kd: "33.02.27.1002", nama: "Bancarkembar", jenis: "Kelurahan", kecamatan_id: "pwt_utara", kecamatan_nama: "Purwokerto Utara", kode_kec: "33.02.27", lat: -7.41157, lng: 109.24439 },
    { id: "33.02.27.1007", kode_kd: "33.02.27.1007", nama: "Bobosan", jenis: "Kelurahan", kecamatan_id: "pwt_utara", kecamatan_nama: "Purwokerto Utara", kode_kec: "33.02.27", lat: -7.40474, lng: 109.22222 },
    { id: "33.02.27.1005", kode_kd: "33.02.27.1005", nama: "Grendeng", jenis: "Kelurahan", kecamatan_id: "pwt_utara", kecamatan_nama: "Purwokerto Utara", kode_kec: "33.02.27", lat: -7.40381, lng: 109.25074 },
    { id: "33.02.27.1006", kode_kd: "33.02.27.1006", nama: "Karangwangkal", jenis: "Kelurahan", kecamatan_id: "pwt_utara", kecamatan_nama: "Purwokerto Utara", kode_kec: "33.02.27", lat: -7.40673, lng: 109.25473 },
    { id: "33.02.27.1004", kode_kd: "33.02.27.1004", nama: "Pabuaran", jenis: "Kelurahan", kecamatan_id: "pwt_utara", kecamatan_nama: "Purwokerto Utara", kode_kec: "33.02.27", lat: -7.39056, lng: 109.24329 },
    { id: "33.02.27.1001", kode_kd: "33.02.27.1001", nama: "Purwanegara", jenis: "Kelurahan", kecamatan_id: "pwt_utara", kecamatan_nama: "Purwokerto Utara", kode_kec: "33.02.27", lat: -7.40592, lng: 109.23125 },
    { id: "33.02.27.1003", kode_kd: "33.02.27.1003", nama: "Sumampir", jenis: "Kelurahan", kecamatan_id: "pwt_utara", kecamatan_nama: "Purwokerto Utara", kode_kec: "33.02.27", lat: -7.39833, lng: 109.23917 },
    { id: "33.02.25.1005", kode_kd: "33.02.25.1005", nama: "Bantarsoka", jenis: "Kelurahan", kecamatan_id: "pwt_barat", kecamatan_nama: "Purwokerto Barat", kode_kec: "33.02.25", lat: -7.42472, lng: 109.21948 },
    { id: "33.02.25.1001", kode_kd: "33.02.25.1001", nama: "Karanglewas Lor", jenis: "Kelurahan", kecamatan_id: "pwt_barat", kecamatan_nama: "Purwokerto Barat", kode_kec: "33.02.25", lat: -7.42175, lng: 109.20169 },
    { id: "33.02.25.1007", kode_kd: "33.02.25.1007", nama: "Kedungwuluh", jenis: "Kelurahan", kecamatan_id: "pwt_barat", kecamatan_nama: "Purwokerto Barat", kode_kec: "33.02.25", lat: -7.42045, lng: 109.22823 },
    { id: "33.02.25.1006", kode_kd: "33.02.25.1006", nama: "Kober", jenis: "Kelurahan", kecamatan_id: "pwt_barat", kecamatan_nama: "Purwokerto Barat", kode_kec: "33.02.25", lat: -7.41448, lng: 109.21862 },
    { id: "33.02.25.1002", kode_kd: "33.02.25.1002", nama: "Pasir Kidul", jenis: "Kelurahan", kecamatan_id: "pwt_barat", kecamatan_nama: "Purwokerto Barat", kode_kec: "33.02.25", lat: -7.41634, lng: 109.19946 },
    { id: "33.02.25.1004", kode_kd: "33.02.25.1004", nama: "Pasirmuncang", jenis: "Kelurahan", kecamatan_id: "pwt_barat", kecamatan_nama: "Purwokerto Barat", kode_kec: "33.02.25", lat: -7.43172, lng: 109.21912 },
    { id: "33.02.25.1003", kode_kd: "33.02.25.1003", nama: "Rejasari", jenis: "Kelurahan", kecamatan_id: "pwt_barat", kecamatan_nama: "Purwokerto Barat", kode_kec: "33.02.25", lat: -7.42086, lng: 109.2129 },
    { id: "33.02.26.1006", kode_kd: "33.02.26.1006", nama: "Arcawinangun", jenis: "Kelurahan", kecamatan_id: "pwt_timur", kecamatan_nama: "Purwokerto Timur", kode_kec: "33.02.26", lat: -7.41608, lng: 109.26049 },
    { id: "33.02.26.1002", kode_kd: "33.02.26.1002", nama: "Kranji", jenis: "Kelurahan", kecamatan_id: "pwt_timur", kecamatan_nama: "Purwokerto Timur", kode_kec: "33.02.26", lat: -7.42569, lng: 109.23625 },
    { id: "33.02.26.1005", kode_kd: "33.02.26.1005", nama: "Mersi", jenis: "Kelurahan", kecamatan_id: "pwt_timur", kecamatan_nama: "Purwokerto Timur", kode_kec: "33.02.26", lat: -7.42728, lng: 109.26725 },
    { id: "33.02.26.1003", kode_kd: "33.02.26.1003", nama: "Purwokerto Lor", jenis: "Kelurahan", kecamatan_id: "pwt_timur", kecamatan_nama: "Purwokerto Timur", kode_kec: "33.02.26", lat: -7.4216, lng: 109.24642 },
    { id: "33.02.26.1004", kode_kd: "33.02.26.1004", nama: "Purwokerto Wetan", jenis: "Kelurahan", kecamatan_id: "pwt_timur", kecamatan_nama: "Purwokerto Timur", kode_kec: "33.02.26", lat: -7.42588, lng: 109.25746 },
    { id: "33.02.26.1001", kode_kd: "33.02.26.1001", nama: "Sokanegara", jenis: "Kelurahan", kecamatan_id: "pwt_timur", kecamatan_nama: "Purwokerto Timur", kode_kec: "33.02.26", lat: -7.41926, lng: 109.23212 },
];

export const BANYUMAS_DESA_LIST: DesaData[] = desaGeometry.map(d => ({ ...d, ...EMPTY_LIVESTOCK_METRICS }));

// Lookup map by ID
const desaMap = new Map<string, DesaData>();
BANYUMAS_DESA_LIST.forEach(d => desaMap.set(d.id, d));

export function getDesaById(id: string): DesaData | undefined {
    return desaMap.get(id);
}

export function getDesaByKecamatan(kecamatanId: string): DesaData[] {
    const kId = kecamatanId.toLowerCase();
    return BANYUMAS_DESA_LIST.filter(d => 
        d.kecamatan_id.toLowerCase() === kId || 
        d.kecamatan_nama.toLowerCase() === kId
    );
}

export function getAllDesa(): DesaData[] {
    return BANYUMAS_DESA_LIST;
}

export type DesaStatus = 'bahaya' | 'waspada' | 'aman';

export function getDesaStatus(desa: DesaData, policy?: EwsThresholdPolicy): DesaStatus {
    const rawZona = (desa.zona || desa.status_zonasi_ews || '').toString().toLowerCase();
    if (rawZona === 'merah') return 'bahaya';
    if (rawZona === 'kuning') return 'waspada';
    if (rawZona === 'hijau') return 'aman';

    const thresholds = resolveEwsThresholds(policy);
    const active = desa.kasus_aktif ?? desa.kasus_total ?? (desa.pmk + desa.lsd);
    if (active >= thresholds.ambang_merah_min) return 'bahaya';
    if (active >= thresholds.ambang_kuning_min) return 'waspada';
    return 'aman';
}

export function getDesaStatusCounts(desaList: DesaData[], policy?: EwsThresholdPolicy): { bahaya: number; waspada: number; aman: number } {
    const counts = { bahaya: 0, waspada: 0, aman: 0 };
    for (const d of desaList) {
        const status = getDesaStatus(d, policy);
        counts[status]++;
    }
    return counts;
}

