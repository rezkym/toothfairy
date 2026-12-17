import { errorResponse } from './http-routes.ts';
import type { Route, RouteResponse } from './http-routes.ts';
import type {
    SessionCommandResult,
    SessionRegistry,
} from './session-registry.ts';
import { errorClass } from './whatsapp-connection.ts';
import type { Log } from './whatsapp-connection.ts';

// Rute sesi per nomor: domains/12-whatsapp-service/backend.md §1, spec.md §4.10.
export type SessionRoutesDeps = {
    registry: SessionRegistry;
    renderQr: (qr: string) => Promise<string>;
    log: Log;
};

const NOT_FOUND = errorResponse(404, 'session_not_found');

function commandFailure(
    result: Extract<SessionCommandResult, { ok: false }>,
    errorCode: string,
): RouteResponse {
    return 'notFound' in result ? NOT_FOUND : errorResponse(500, errorCode);
}

export function createSessionRoutes(deps: SessionRoutesDeps): Route[] {
    const { registry, renderQr, log } = deps;

    const pairingQr = async (key: string): Promise<RouteResponse> => {
        const connection = registry.get(key);

        if (connection === null) {
            return NOT_FOUND;
        }

        const qr = connection.getQr();

        try {
            return {
                status: 200,
                body: { qr: qr === null ? null : await renderQr(qr) },
            };
        } catch (error) {
            log('error', 'qr_render_failed', {
                error_class: errorClass(error),
            });

            return errorResponse(500, 'qr_render_failed');
        }
    };

    const reset = async (key: string): Promise<RouteResponse> => {
        const result = await registry.reset(key);

        if (!result.ok) {
            return commandFailure(result, 'reset_failed');
        }

        const connection = registry.get(key);

        // Sesi dihapus perintah lain di antara reset dan jawaban ini.
        if (connection === null) {
            return NOT_FOUND;
        }

        return {
            status: 200,
            body: {
                key,
                connection: connection.getState(),
                device_unlinked: result.deviceUnlinked,
            },
        };
    };

    const remove = async (key: string): Promise<RouteResponse> => {
        const result = await registry.remove(key);

        return result.ok
            ? {
                  status: 200,
                  body: { key, device_unlinked: result.deviceUnlinked },
              }
            : commandFailure(result, 'delete_failed');
    };

    return [
        {
            method: 'GET',
            pattern: '/internal/sessions',
            handle: () =>
                Promise.resolve({
                    status: 200,
                    body: {
                        sessions: registry.list().map((session) => ({
                            key: session.key,
                            connection: session.state,
                            account: session.account,
                            last_connected_at:
                                session.lastConnectedAt?.toISOString() ?? null,
                        })),
                    },
                }),
        },
        {
            method: 'DELETE',
            pattern: '/internal/sessions/{key}',
            handle: ({ params }) => remove(params.key ?? ''),
        },
        {
            method: 'GET',
            pattern: '/internal/sessions/{key}/pairing-qr',
            handle: ({ params }) => pairingQr(params.key ?? ''),
        },
        {
            method: 'POST',
            pattern: '/internal/sessions/{key}/reset',
            handle: ({ params }) => reset(params.key ?? ''),
        },
    ];
}
