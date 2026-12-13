<?php

declare(strict_types=1);

/**
 * Kelas abstrak dasar Service untuk logika bisnis dan pemformatan di Modul Manager.
 */
abstract class BaseManagerService
{
    private const SHORT_DAYS_ID = [
        1 => 'Sen',
        2 => 'Sel',
        3 => 'Rab',
        4 => 'Kam',
        5 => 'Jum',
        6 => 'Sab',
        7 => 'Min',
    ];

    private const FULL_DAYS_ID = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    private const SHORT_MONTHS_ID = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    /**
     * Mengonversi nilai numerik/desimal dari database menjadi integer bulat (Rupiah).
     */
    protected function toIntAmount(mixed $value): int
    {
        return (int) round((float) ($value ?? 0));
    }

    /**
     * Mengembalikan nama hari singkat Bahasa Indonesia berdasarkan ISO-8601 (1=Sen .. 7=Min).
     */
    protected function formatIndonesianShortDay(int $isoDayOfWeek): string
    {
        return self::SHORT_DAYS_ID[$isoDayOfWeek] ?? '';
    }

    /**
     * Mengembalikan nama hari lengkap Bahasa Indonesia berdasarkan ISO-8601 (1=Senin .. 7=Minggu).
     */
    protected function formatIndonesianFullDay(int $isoDayOfWeek): string
    {
        return self::FULL_DAYS_ID[$isoDayOfWeek] ?? '';
    }

    /**
     * Mengembalikan nama bulan singkat Bahasa Indonesia berdasarkan nomor bulan (1=Jan .. 12=Des).
     */
    protected function formatIndonesianShortMonth(int $month): string
    {
        return self::SHORT_MONTHS_ID[$month] ?? '';
    }
}
