<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

/**
 * Data master demo "Toko Maju Jaya" (Fase 12): 50 produk dalam 7 kategori, pelanggan, dan supplier.
 * Harga dalam rupiah per satuan dasar; `box` = isi satu kotak dalam satuan dasar.
 */
final class DemoCatalog
{
    /**
     * Kategori → supplier yang memasok kategori itu.
     *
     * @var array<string, string>
     */
    public const CATEGORIES = [
        'Sembako' => 'S-0001',
        'Minuman' => 'S-0002',
        'Makanan Ringan' => 'S-0003',
        'Bumbu Dapur' => 'S-0003',
        'Perlengkapan Mandi' => 'S-0004',
        'Kebersihan Rumah' => 'S-0004',
        'Jasa' => '',
    ];

    /**
     * @return list<array{sku: string, name: string, category: string, cost: int, price: int, min: int, box: int|null, service?: bool}>
     */
    public static function products(): array
    {
        $rows = [
            // Sembako
            ['BRS-5KG', 'Beras Premium 5 kg', 'Sembako', 70000, 78000, 20, 4],
            ['BRS-10KG', 'Beras Medium 10 kg', 'Sembako', 125000, 139000, 10, null],
            ['MNY-1L', 'Minyak Goreng 1 L', 'Sembako', 16200, 18500, 48, 12],
            ['MNY-2L', 'Minyak Goreng 2 L', 'Sembako', 32000, 36500, 24, 6],
            ['GLP-1KG', 'Gula Pasir 1 kg', 'Sembako', 15500, 17800, 40, 20],
            ['TPG-1KG', 'Tepung Terigu 1 kg', 'Sembako', 11000, 13000, 30, 10],
            ['GRM-500', 'Garam Dapur 500 g', 'Sembako', 3500, 5000, 48, 24],
            ['KCP-600', 'Kecap Manis 600 ml', 'Sembako', 19000, 22500, 24, 12],
            ['MIE-GRG', 'Mi Instan Goreng', 'Sembako', 2600, 3500, 120, 40],
            ['MIE-KUA', 'Mi Instan Kuah', 'Sembako', 2500, 3300, 120, 40],
            ['SRD-425', 'Sarden Kaleng 425 g', 'Sembako', 18000, 21500, 24, 24],
            ['SKM-370', 'Susu Kental Manis 370 g', 'Sembako', 11000, 13000, 48, 48],
            // Minuman
            ['AIR-600', 'Air Mineral 600 ml', 'Minuman', 2900, 4000, 96, 24],
            ['AIR-1500', 'Air Mineral 1,5 L', 'Minuman', 4800, 6500, 48, 12],
            ['AIR-GLN', 'Air Mineral Galon 19 L', 'Minuman', 17000, 22000, 20, null],
            ['TEH-350', 'Teh Botol 350 ml', 'Minuman', 3600, 5000, 48, 24],
            ['KPI-SCH', 'Kopi Sachet isi 10', 'Minuman', 11000, 13500, 24, 12],
            ['TEH-CLP', 'Teh Celup isi 25', 'Minuman', 6500, 8000, 24, 24],
            ['SUS-UHT', 'Susu UHT 1 L', 'Minuman', 17500, 20500, 24, 12],
            ['JUS-250', 'Minuman Jus 250 ml', 'Minuman', 3300, 4500, 48, 24],
            ['ISO-500', 'Minuman Isotonik 500 ml', 'Minuman', 5200, 7000, 48, 24],
            ['SRP-650', 'Sirup 650 ml', 'Minuman', 18500, 22000, 12, 12],
            // Makanan ringan
            ['KRP-200', 'Keripik Singkong 200 g', 'Makanan Ringan', 8500, 11000, 20, 20],
            ['BSK-650', 'Biskuit Kaleng 650 g', 'Makanan Ringan', 42000, 49000, 6, 6],
            ['WFR-COK', 'Wafer Cokelat', 'Makanan Ringan', 3100, 4000, 48, 48],
            ['KCG-250', 'Kacang Garing 250 g', 'Makanan Ringan', 9800, 12500, 24, 24],
            ['CKL-BTG', 'Cokelat Batang', 'Makanan Ringan', 9000, 11500, 24, 24],
            ['PRM-50', 'Permen isi 50', 'Makanan Ringan', 8500, 11000, 12, 24],
            ['RTI-TWR', 'Roti Tawar', 'Makanan Ringan', 13500, 16000, 10, null],
            // Bumbu dapur
            ['KLD-100', 'Kaldu Ayam Bubuk 100 g', 'Bumbu Dapur', 4300, 5500, 48, 48],
            ['SMB-340', 'Saus Sambal 340 ml', 'Bumbu Dapur', 9200, 11500, 24, 24],
            ['TMT-340', 'Saus Tomat 340 ml', 'Bumbu Dapur', 8800, 11000, 24, 24],
            ['BMB-RDG', 'Bumbu Instan Rendang', 'Bumbu Dapur', 4200, 5500, 24, 48],
            ['PNY-250', 'Penyedap Rasa 250 g', 'Bumbu Dapur', 9500, 12000, 24, 24],
            ['LDA-50', 'Lada Bubuk 50 g', 'Bumbu Dapur', 5600, 7500, 24, 48],
            // Perlengkapan mandi
            ['SBN-BTG', 'Sabun Mandi Batang', 'Perlengkapan Mandi', 3800, 5000, 72, 72],
            ['SMP-170', 'Sampo 170 ml', 'Perlengkapan Mandi', 16500, 20000, 24, 24],
            ['PSG-190', 'Pasta Gigi 190 g', 'Perlengkapan Mandi', 11500, 14000, 36, 36],
            ['SKG-01', 'Sikat Gigi', 'Perlengkapan Mandi', 6500, 8500, 24, 12],
            ['TSU-250', 'Tisu Wajah 250 lembar', 'Perlengkapan Mandi', 11000, 13500, 24, 24],
            ['SBC-450', 'Sabun Cair 450 ml', 'Perlengkapan Mandi', 18000, 22000, 12, 12],
            // Kebersihan rumah
            ['DTJ-800', 'Deterjen Bubuk 800 g', 'Kebersihan Rumah', 17500, 21000, 24, 12],
            ['SCP-800', 'Sabun Cuci Piring 800 ml', 'Kebersihan Rumah', 13500, 16500, 24, 12],
            ['PBL-800', 'Pembersih Lantai 800 ml', 'Kebersihan Rumah', 12500, 15500, 12, 12],
            ['PBK-425', 'Pembersih Kaca 425 ml', 'Kebersihan Rumah', 10500, 13000, 12, 24],
            ['PWG-900', 'Pewangi Pakaian 900 ml', 'Kebersihan Rumah', 15000, 18500, 12, 12],
            ['KTS-20', 'Kantong Sampah isi 20', 'Kebersihan Rumah', 7500, 10000, 24, 24],
            ['OBN-BKR', 'Obat Nyamuk Bakar', 'Kebersihan Rumah', 6000, 7500, 24, 30],
        ];

        $products = array_map(fn (array $row): array => [
            'sku' => $row[0],
            'name' => $row[1],
            'category' => $row[2],
            'cost' => $row[3],
            // Harga jual minimal 140% harga pokok, dibulatkan ke Rp500 ke atas.
            'price' => max($row[4], (int) (ceil($row[3] * 1.4 / 500) * 500)),
            'min' => $row[5],
            'box' => $row[6],
        ], $rows);

        $products[] = ['sku' => 'JS-ANTAR', 'name' => 'Jasa Antar Barang', 'category' => 'Jasa', 'cost' => 0, 'price' => 50000, 'min' => 0, 'box' => null, 'service' => true];
        $products[] = ['sku' => 'JS-BONGKAR', 'name' => 'Jasa Bongkar Muat', 'category' => 'Jasa', 'cost' => 0, 'price' => 75000, 'min' => 0, 'box' => null, 'service' => true];

        return $products;
    }

    /**
     * Pelanggan kredit. `branch` = cabang yang melayani (PST/BDG).
     *
     * @return list<array<string, mixed>>
     */
    public static function customers(): array
    {
        return [
            ['code' => 'UMUM', 'name' => 'Pelanggan Umum'],
            ['code' => 'C-0001', 'name' => 'PT Sinar Jaya Abadi', 'npwp' => '01.234.567.8-901.000', 'phone' => '021-5550101', 'credit_limit' => '150000000', 'payment_term_days' => 30, 'is_pkp' => true, 'branch' => 'PST'],
            ['code' => 'C-0002', 'name' => 'Warung Bu Tini', 'phone' => '0812-3456-7890', 'credit_limit' => '2000000', 'payment_term_days' => 7],
            ['code' => 'C-0003', 'name' => 'Toko Berkah Sentosa', 'phone' => '021-5550133', 'credit_limit' => '40000000', 'payment_term_days' => 14, 'branch' => 'PST'],
            ['code' => 'C-0004', 'name' => 'Minimarket Sejahtera', 'npwp' => '02.345.678.9-012.000', 'phone' => '021-5550177', 'credit_limit' => '100000000', 'payment_term_days' => 30, 'is_pkp' => true, 'branch' => 'PST'],
            ['code' => 'C-0005', 'name' => 'Koperasi Karyawan Maju', 'phone' => '021-5550190', 'credit_limit' => '60000000', 'payment_term_days' => 30, 'branch' => 'PST'],
            ['code' => 'C-0006', 'name' => 'Warung Pak Darto', 'phone' => '0813-2200-4411', 'credit_limit' => '15000000', 'payment_term_days' => 14, 'branch' => 'BDG'],
            ['code' => 'C-0007', 'name' => 'CV Mitra Rasa Bandung', 'npwp' => '03.456.789.0-423.000', 'phone' => '022-4200300', 'credit_limit' => '60000000', 'payment_term_days' => 30, 'is_pkp' => true, 'branch' => 'BDG'],
            ['code' => 'C-0008', 'name' => 'Rumah Makan Sederhana', 'phone' => '021-5550212', 'credit_limit' => '40000000', 'payment_term_days' => 14, 'branch' => 'PST'],
            ['code' => 'C-0009', 'name' => 'Kantin Sekolah Harapan', 'phone' => '022-4200355', 'credit_limit' => '20000000', 'payment_term_days' => 14, 'branch' => 'BDG'],
            ['code' => 'C-0010', 'name' => 'Hotel Melati Indah', 'npwp' => '04.567.890.1-015.000', 'phone' => '021-5550299', 'credit_limit' => '80000000', 'payment_term_days' => 30, 'is_pkp' => true, 'branch' => 'PST'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function suppliers(): array
    {
        return [
            ['code' => 'S-0001', 'name' => 'CV Tani Makmur', 'contact_person' => 'Ibu Sari', 'phone' => '022-7770202', 'payment_term_days' => 14, 'is_pkp' => true],
            ['code' => 'S-0002', 'name' => 'UD Sumber Rejeki', 'contact_person' => 'Pak Budi', 'payment_term_days' => 0],
            ['code' => 'S-0003', 'name' => 'PT Pangan Nusantara Distribusi', 'contact_person' => 'Bu Rina', 'phone' => '021-4400188', 'npwp' => '05.678.901.2-034.000', 'payment_term_days' => 30, 'is_pkp' => true],
            ['code' => 'S-0004', 'name' => 'CV Bersih Sejahtera', 'contact_person' => 'Pak Hendra', 'phone' => '021-4400221', 'npwp' => '06.789.012.3-045.000', 'payment_term_days' => 21, 'is_pkp' => true],
        ];
    }
}
