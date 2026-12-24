<?php

namespace App\Support;

use Illuminate\Http\Request;
use Inertia\Support\Header;

/**
 * Permintaan ulang sebagian Inertia yang hanya meminta notifikasi (lonceng): respons tidak memuat prop halaman, jadi bukan
 * pembukaan data medis (domains/06-clinical-records/spec.md §4.14). Bentuk lain apa pun dianggap pembukaan.
 */
class NotificationOnlyReload
{
    public static function matches(Request $request, string $component): bool
    {
        return $request->header(Header::PARTIAL_COMPONENT) === $component
            && $request->header(Header::PARTIAL_ONLY) === 'notifications'
            && ! $request->hasHeader(Header::PARTIAL_EXCEPT);
    }
}
