<?php

namespace App\Http\Controllers;

use App\Actions\MedicalFiles\DownloadMedicalFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Satu-satunya jalan membaca file lampiran medis; dipakai staf dan pasien [04-security-privacy.md §File, FILE-04, D-185]. */
class MedicalFileDownloadController extends Controller
{
    public function __invoke(Request $request, Media $media, DownloadMedicalFile $downloadMedicalFile): StreamedResponse
    {
        $downloadMedicalFile->handle($media, $request->user());

        // 04-security-privacy.md §File: gambar inline, selain itu (PDF) attachment. Tipe dari ISI file saat unggah (FILE-08), bukan dari nama.
        $disposition = str_starts_with($media->mime_type, 'image/') ? 'inline' : 'attachment';

        return Storage::disk($media->disk)->response($media->getPathRelativeToRoot(), $this->downloadName($media), [
            'Content-Type' => $media->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $disposition);
    }

    /** Nama asli (tersanitasi saat unggah) + ekstensi dari file disk; bukan nama acak disk. `/` dan `\` tidak sah di header. */
    private function downloadName(Media $media): string
    {
        return str_replace(['/', '\\'], '-', $media->name).'.'.pathinfo($media->file_name, PATHINFO_EXTENSION);
    }
}
