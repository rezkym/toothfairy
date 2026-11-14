<?php

use App\Actions\Admin\CleanAuditLogs;
use Spatie\Activitylog\Actions\LogActivityAction;

/*
 * Hanya yang berbeda dari bawaan paket; nilai lain mengikuti config paket. Key `actions` ditulis lengkap karena
 * penggabungan config paket hanya selevel atas.
 */
return [

    // Audit log lebih tua dari 365 hari dihapus oleh jadwal harian `activitylog:clean` [D-220 (4)].
    'clean_after_days' => 365,

    // Pembersihan mengecualikan log `medical-records` dan `medical-files` (CleanAuditLogs::RETAINED_LOG_NAMES).
    'actions' => [
        'log_activity' => LogActivityAction::class,
        'clean_log' => CleanAuditLogs::class,
    ],
];
