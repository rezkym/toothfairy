<?php

namespace App\Enums;

/** Peran nomor tujuan pesan pendaftaran: HP pasien (atau anggota) atau HP akun induk (domains/01-auth-account/spec.md §HP anggota dan penerima). */
enum WhatsappRecipientRole: string
{
    case Patient = 'patient';
    case Account = 'account';
}
