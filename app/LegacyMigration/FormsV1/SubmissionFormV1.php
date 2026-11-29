<?php

namespace App\LegacyMigration\FormsV1;

/**
 * Isian Form pengajuan v1 (keputusan builder 3): sama untuk semua jenis; hanya Judul dan Skema wajib
 * supaya pengajuan v1 yang berjalan tidak tertahan celah data v1.
 */
final class SubmissionFormV1
{
    public const FIELDS = [
        'judul' => ['type' => 'submission_title', 'label' => 'Judul', 'required' => true],
        'abstrak' => ['type' => 'textarea', 'label' => 'Abstrak', 'required' => false],
        'kata_kunci' => ['type' => 'text', 'label' => 'Kata Kunci', 'required' => false],
        'judul_en' => ['type' => 'text', 'label' => 'Judul (Bahasa Inggris)', 'required' => false],
        'abstrak_en' => ['type' => 'textarea', 'label' => 'Abstrak (Bahasa Inggris)', 'required' => false],
        'kata_kunci_en' => ['type' => 'text', 'label' => 'Kata Kunci (Bahasa Inggris)', 'required' => false],
        'skema' => ['type' => 'scheme_selector', 'label' => 'Skema', 'required' => true],
        'tkt' => ['type' => 'text', 'label' => 'Kategori TKT (v1)', 'required' => false],
        'fokus' => ['type' => 'text', 'label' => 'Fokus Riset', 'required' => false],
        'telepon' => ['type' => 'phone', 'label' => 'Nomor Telepon', 'required' => false],
        'total_dana' => ['type' => 'number', 'label' => 'Total Dana Diajukan', 'required' => false],
        'dana_pribadi' => ['type' => 'number', 'label' => 'Dana Pribadi', 'required' => false],
        'dana_lain' => ['type' => 'number', 'label' => 'Dana Lain', 'required' => false],
        'proposal' => ['type' => 'file', 'label' => 'Berkas Proposal', 'required' => false],
    ];
}
