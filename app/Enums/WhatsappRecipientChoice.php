<?php

namespace App\Enums;

/** Pilihan petugas untuk anggota keluarga ber-HP: anggota saja, atau anggota dan akun induk (domains/01-auth-account/spec.md §HP anggota dan penerima, D-659). */
enum WhatsappRecipientChoice: string
{
    case Member = 'member';
    case MemberAndAccount = 'member_and_account';
}
