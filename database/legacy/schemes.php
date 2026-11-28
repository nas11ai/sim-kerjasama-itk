<?php

/*
 * Batas skema untuk migrasi data v1. v1 tidak menyimpan batas dana, anggota, dan
 * durasi, jadi pemilik mengisinya untuk setiap skema AKTIF (kunci = id skema v1).
 * Nama di komentar hanya penanda; sumbernya dump v1.
 *
 *   max_budget      rupiah utuh, bilangan bulat > 0
 *   max_members     jumlah anggota tim AKTIF yang dihitung AddResearchMember::guardCapacity();
 *                   0 berarti tidak dibatasi (Scheme::memberLimit())
 *   duration_months bulan, bilangan bulat > 0
 *
 * Entri yang salah satu nilainya null dianggap belum diisi, dan langkah `skema`
 * berhenti menyebut semua id yang masih kosong. Skema nonaktif boleh dikosongkan:
 * nilainya diturunkan dari pengajuan v1 dan dilaporkan.
 */
return [
    7 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Program Pengembangan Kewirausahaan (PPK)
    10 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Program Mahasiswa Mengabdi Desa (PMMD)
    18 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Penelitian Unggulan Fokus Riset (PUFR)
    22 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Program Abdimas Mandiri (PAR)
    25 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Program Pengembangan Desa (PPD)
    34 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Riset Dosen Pemula (RDP)
    35 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Riset Kerjasama Dalam Negeri (RKDN)
    36 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Riset Kerjasama Luar Negeri (RKLN)
    37 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Riset Tenaga Kependidikan (RTK)
    38 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Riset Kebijakan Strategis (RKS)
    39 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Riset Pendukung IKN (RPI)
    40 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Riset Inovasi (RI)
    41 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Riset Hilirisasi (RH)
    46 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Riset Konektivitas Nusantara (RKN)
    48 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Riset Stimulus Start Up (RSS)
    49 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Riset Pengembangan Pusat Unggulan Iptek (RPP PUI)
    51 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Penelitian Mandiri (PM)
    52 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Penelitian Kemitraan
    57 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Penelitian Berbasis Luaran
    59 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Riset Pascasarjana (RP)
    61 => ['max_budget' => null, 'max_members' => null, 'duration_months' => null], // Pengmas Kemitraan
];
