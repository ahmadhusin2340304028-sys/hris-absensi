<?php

namespace App\Enums;

enum ReportType: string
{
    case Summary = 'rekap';
    case Lateness = 'keterlambatan';
    case Absence = 'ketidakhadiran';
    case Overtime = 'lembur';

    public function label(): string
    {
        return match ($this) {
            self::Summary => 'Rekap kehadiran',
            self::Lateness => 'Keterlambatan',
            self::Absence => 'Ketidakhadiran',
            self::Overtime => 'Lembur',
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::Summary => 'Laporan Rekapitulasi Kehadiran',
            self::Lateness => 'Laporan Keterlambatan',
            self::Absence => 'Laporan Ketidakhadiran',
            self::Overtime => 'Laporan Lembur',
        };
    }

    public function isDetail(): bool
    {
        return $this !== self::Summary;
    }

    /**
     * Judul kolom. Urutannya harus sama dengan baris dari AttendanceReportService.
     *
     * @return array<int, string>
     */
    public function headings(): array
    {
        return match ($this) {
            self::Summary => [
                'No. pegawai', 'Nama', 'Departemen', 'Hadir (hari)', 'Terlambat (kali)', 'Izin (hari)', 'Sakit (hari)',
                'Cuti (hari)', 'Alpha (hari)', 'Total terlambat (menit)', 'Total kerja (menit)', 'Total lembur (menit)',
            ],
            self::Lateness => ['Tanggal', 'No. pegawai', 'Nama', 'Departemen', 'Shift', 'Jam masuk', 'Terlambat (menit)'],
            self::Absence => ['Tanggal', 'No. pegawai', 'Nama', 'Departemen', 'Status', 'Keterangan'],
            self::Overtime => ['Tanggal', 'No. pegawai', 'Nama', 'Departemen', 'Shift', 'Jam masuk', 'Jam pulang', 'Lembur (menit)'],
        };
    }

    /**
     * Indeks kolom angka (rata kanan).
     *
     * @return array<int, int>
     */
    public function numericColumns(): array
    {
        return match ($this) {
            self::Summary => range(3, 11),
            self::Lateness => [6],
            self::Absence => [],
            self::Overtime => [7],
        };
    }
}
