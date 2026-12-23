<?php

$header = "[:app]\nPendaftaran atas nama :nama\n";
$schedule = ":hari_tanggal\npukul :jam_mulai–:jam_selesai, :dokter, :cabang.";
$footer = "\n\nLihat rinciannya di website klinik\n:penutup";

return [
    'approved' => $header."DISETUJUI\n".$schedule.$footer,
    'rejected' => $header."DITOLAK\n".$schedule.':baris_alasan'.$footer,
    'rescheduled' => $header.'DIPINDAHKAN ke '.$schedule.':baris_alasan'.$footer,
    'cancelled_by_staff' => $header."DIBATALKAN oleh petugas\n".$schedule.':baris_alasan'.$footer,
    'cancelled_by_system' => "Pendaftaran atas nama :nama untuk\n"
        .":hari_tanggal pukul :jam_mulai–:jam_selesai\n"
        ."DIBATALKAN karena belum disetujui\n"
        ."sebelum batas waktu. Silakan pilih jadwal\n"
        .'lain di website klinik.',
    'cancelled_with_session' => $header."DIBATALKAN karena sesi dibatalkan\n".$schedule.':baris_alasan'.$footer,
    'no_show' => $header."TIDAK HADIR\n".$schedule.$footer,
    'session_delayed' => $header."JADWAL MUNDUR\n".$schedule
        ."\nPelayanan diperkirakan mundur sekitar :menit_mundur menit.\nTerima kasih atas kesabaran Anda.".$footer,
    'reason' => 'Alasan: :alasan.',
    'contact' => 'atau hubungi :kontak.',
    'staff_contact' => 'atau hubungi petugas klinik.',
];
