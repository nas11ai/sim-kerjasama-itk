<?php

namespace App\LegacyMigration\Report;

/**
 * Jenis temuan pada laporan migrasi. Rencana berikutnya menambah kasus.
 */
enum FindingCode: string
{
    case OrphanReference = 'orphan_reference';
    case DuplicateEmail = 'duplicate_email';
    case InvalidEmail = 'invalid_email';
    case UserWithoutProfile = 'user_without_profile';
    case UserWithoutRole = 'user_without_role';
    case MissingNidn = 'missing_nidn';
    case DuplicateNidn = 'duplicate_nidn';
    case ShiftedColumn = 'shifted_column';
    case UnknownStatus = 'unknown_status';
    case ActiveSubmissionConflict = 'active_submission_conflict';
    case SkippedByRule = 'skipped_by_rule';
    case InvalidValue = 'invalid_value';
    case MissingFile = 'missing_file';
    case RejectedFile = 'rejected_file';
    case CreatedReference = 'created_reference';
    case DerivedValue = 'derived_value';
    case UnverifiedRegistration = 'unverified_registration';
    case DuplicateRow = 'duplicate_row';
    case UnsentDraft = 'unsent_draft';
    case EmptyRow = 'empty_row';
    case OperatorFollowUp = 'operator_follow_up';
    case InactiveRow = 'inactive_row';
    case NotMigrated = 'not_migrated';
    case InvariantViolation = 'invariant_violation';
    case AcceptedException = 'accepted_exception';
    case UnexplainedDifference = 'unexplained_difference';
    case OwnerSample = 'owner_sample';
    case RetiredReference = 'retired_reference';

    /**
     * Judul bagian laporan.
     */
    public function label(): string
    {
        return match ($this) {
            self::OrphanReference => 'Rujukan yatim (baris induk tidak ada)',
            self::DuplicateEmail => 'Email ganda',
            self::InvalidEmail => 'Email tidak valid',
            self::UserWithoutProfile => 'Pengguna tanpa profil',
            self::UserWithoutRole => 'Pengguna tanpa peran',
            self::MissingNidn => 'NIDN kosong',
            self::DuplicateNidn => 'NIDN ganda',
            self::ShiftedColumn => 'Kolom bergeser',
            self::UnknownStatus => 'Status tidak dikenal',
            self::ActiveSubmissionConflict => 'Pengajuan aktif ganda (BR-SM-01)',
            self::SkippedByRule => 'Dilewati oleh berkas aturan',
            self::InvalidValue => 'Nilai sumber tidak sesuai bentuk kolom',
            self::MissingFile => 'File hilang',
            self::RejectedFile => 'File ditolak',
            self::CreatedReference => 'Data acuan dibuat karena tidak ada padanan',
            self::DerivedValue => 'Nilai diturunkan dari data lain',
            self::UnverifiedRegistration => 'Pendaftaran belum diverifikasi email',
            self::DuplicateRow => 'Baris ganda, digabung',
            self::UnsentDraft => 'Draf belum dikirim, tidak dipindah',
            self::EmptyRow => 'Baris tanpa isi, tidak dipindah',
            self::OperatorFollowUp => 'Tindak lanjut operator',
            self::InactiveRow => 'Baris nonaktif di v1, tidak dipindah',
            self::NotMigrated => 'Tidak dipindah menurut keputusan migrasi',
            self::InvariantViolation => 'Pelanggaran invarian v2',
            self::AcceptedException => 'Pengecualian yang diterima',
            self::UnexplainedDifference => 'Selisih tanpa penjelasan',
            self::OwnerSample => 'Contoh uji pemilik',
            self::RetiredReference => 'Data acuan bawaan dinonaktifkan',
        };
    }
}
