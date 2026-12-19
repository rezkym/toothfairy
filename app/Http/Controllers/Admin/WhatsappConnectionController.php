<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\AuditWhatsappSession;
use App\Actions\Admin\ConnectWhatsappBranch;
use App\Actions\Admin\DeleteWhatsappSession;
use App\Actions\Admin\ListWhatsappDeliveries;
use App\Actions\Admin\ResetWhatsappPairing;
use App\Enums\WhatsappConnectionState;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManageWhatsappSessionRequest;
use App\Http\Requests\Admin\PagedSearchListRequest;
use App\Http\Requests\Admin\ShowWhatsappConnectionRequest;
use App\Http\Resources\WhatsappDeliveryAttemptResource;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\Branch;
use App\Models\User;
use App\Support\WhatsappNumberRows;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class WhatsappConnectionController extends Controller
{
    public function __construct(
        private readonly WhatsappServiceClient $whatsappServiceClient,
        private readonly WhatsappNumberRows $numberRows,
        private readonly AuditWhatsappSession $auditWhatsappSession,
    ) {}

    /** Status per nomor tanpa cache. Pengiriman OTP hanya untuk Superadmin [D-890]. */
    public function show(ShowWhatsappConnectionRequest $request, ListWhatsappDeliveries $listDeliveries): Response
    {
        return $this->page($request, $listDeliveries);
    }

    /** Permintaan QR untuk satu sesi dicatat dalam audit [D-885]. */
    public function qr(ManageWhatsappSessionRequest $request, ListWhatsappDeliveries $listDeliveries, ?Branch $branch = null): Response
    {
        return $this->page($request, $listDeliveries, ['session' => $this->sessionKey($branch), 'name' => $branch->name ?? trans('whatsapp.main_number_label')]);
    }

    /** Sambung ulang satu sesi (nomor utama atau cabang): sukses menuju halaman QR sesi itu, gagal kembali ke halaman status [D-881, D-885]. */
    public function reset(ManageWhatsappSessionRequest $request, ResetWhatsappPairing $resetWhatsappPairing, ?Branch $branch = null): RedirectResponse
    {
        $name = $this->sessionName($branch);

        try {
            $deviceUnlinked = $resetWhatsappPairing->handle($request->user(), $this->sessionKey($branch));
        } catch (WhatsappServiceUnavailable) {
            $this->toast('error', trans('whatsapp.session_reset_failed', ['name' => $name]));

            return to_route('admin.whatsapp.show');
        }

        $this->toast($deviceUnlinked ? 'success' : 'warning', trans($deviceUnlinked ? 'whatsapp.session_reset_started' : 'whatsapp.session_reset_device_not_unlinked', ['name' => $name]));

        return $this->qrRedirect($branch);
    }

    /** "Hubungkan" nomor satu cabang yang belum punya sesi [D-885, D-888]. */
    public function connect(ManageWhatsappSessionRequest $request, ConnectWhatsappBranch $connectWhatsappBranch, Branch $branch): RedirectResponse
    {
        try {
            $started = $connectWhatsappBranch->handle($request->user(), $branch);
        } catch (WhatsappServiceUnavailable) {
            $this->toast('error', trans('whatsapp.branch_connect_failed', ['name' => $branch->name]));

            return to_route('admin.whatsapp.show');
        }

        if (! $started) {
            $this->toast('warning', trans('whatsapp.branch_connect_already_set', ['name' => $branch->name]));

            return to_route('admin.whatsapp.show');
        }

        $this->toast('success', trans('whatsapp.branch_connect_started', ['name' => $branch->name]));

        return $this->qrRedirect($branch);
    }

    /** Hapus sesi: cabang kembali memakai nomor utama; nomor utama dibuka ulang dengan QR baru [D-885]. */
    public function destroy(ManageWhatsappSessionRequest $request, DeleteWhatsappSession $deleteWhatsappSession, ?Branch $branch = null): RedirectResponse
    {
        $name = $this->sessionName($branch);

        try {
            $deviceUnlinked = $deleteWhatsappSession->handle($request->user(), $this->sessionKey($branch));
        } catch (WhatsappServiceUnavailable $unavailable) {
            $notFound = $unavailable->errorCode === WhatsappServiceUnavailable::SESSION_NOT_FOUND;
            $this->toast($notFound ? 'info' : 'error', trans($notFound ? 'whatsapp.session_delete_not_found' : 'whatsapp.session_delete_failed', ['name' => $name]));

            return to_route('admin.whatsapp.show');
        }

        if (! $deviceUnlinked) {
            $this->toast('warning', trans('whatsapp.session_delete_device_not_unlinked', ['name' => $name]));
        } else {
            $this->toast('success', trans($branch === null ? 'whatsapp.main_session_deleted' : 'whatsapp.branch_session_deleted', ['name' => $name]));
        }

        return $branch === null ? to_route('admin.whatsapp.main.qr') : to_route('admin.whatsapp.show');
    }

    /**
     * @param  array{session: string, name: string}|null  $pairing
     */
    private function page(PagedSearchListRequest $request, ListWhatsappDeliveries $listDeliveries, ?array $pairing = null): Response
    {
        $isSuperadmin = Gate::allows('manage-whatsapp-main');
        $numbers = null;
        $pairingState = null;
        $pairingQr = null;
        $serviceError = null;

        try {
            $sessions = $this->whatsappServiceClient->sessions();
            if ($isSuperadmin && ! isset($sessions[WhatsappServiceClient::MAIN_SESSION])) {
                throw WhatsappServiceUnavailable::unexpectedResponse();
            }

            $numbers = $this->numberRows->handle($request->user(), $isSuperadmin, $sessions);

            if ($pairing !== null) {
                $pairingStatus = $sessions[$pairing['session']] ?? null;
                $pairingState = $pairingStatus === null ? WhatsappNumberRows::NOT_CONFIGURED : $pairingStatus->state->value;

                if ($pairingStatus?->state === WhatsappConnectionState::NeedsPairing) {
                    $pairingQr = $this->requestAuditedQr($request->user(), $pairing['session']);
                }
            }
        } catch (WhatsappServiceUnavailable $unavailable) {
            $serviceError = ['code' => $unavailable->errorCode, 'message' => $unavailable->getMessage()];
        }

        $response = Inertia::render('admin/whatsapp', [
            'numbers' => $numbers,
            'pairing' => $pairing === null ? null : [...$pairing, 'state' => $pairingState, 'qr' => $pairingQr],
            'serviceError' => $serviceError,
            'checkedAt' => now()->toISOString(),
            'deliveries' => $isSuperadmin ? WhatsappDeliveryAttemptResource::collection($listDeliveries->handle($request->validated('q'), $request->perPage())) : null,
            'filters' => $isSuperadmin ? ['q' => $request->validated('q')] : null,
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * Minta QR satu sesi untuk halaman QR dan catat `open_whatsapp_qr` [D-481]: `success` bila gambar diterima, `unavailable` bila
     * layanan menjawab QR belum siap, `failed` (dengan kode galat) bila layanan galat; galatnya dilempar ulang.
     */
    private function requestAuditedQr(User $actor, string $session): ?string
    {
        try {
            $qr = $this->whatsappServiceClient->pairingQr($session);
        } catch (WhatsappServiceUnavailable $unavailable) {
            $this->auditWhatsappSession->handle($actor, 'open_whatsapp_qr', $session, 'failed', null, $unavailable->errorCode);

            throw $unavailable;
        }

        $this->auditWhatsappSession->handle($actor, 'open_whatsapp_qr', $session, $qr === null ? 'unavailable' : 'success', null, null);

        return $qr;
    }

    private function sessionKey(?Branch $branch): string
    {
        return $branch === null ? WhatsappServiceClient::MAIN_SESSION : $this->whatsappServiceClient->branchSession($branch->id);
    }

    /** Nama sesi di kalimat toast: nama cabang, atau "nomor utama". */
    private function sessionName(?Branch $branch): string
    {
        return $branch->name ?? trans('whatsapp.main_number_name');
    }

    private function qrRedirect(?Branch $branch): RedirectResponse
    {
        return $branch === null ? to_route('admin.whatsapp.main.qr') : to_route('admin.whatsapp.branches.qr', $branch);
    }

    private function toast(string $type, string $message): void
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);
    }
}
