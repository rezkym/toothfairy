// Alamat laporan hasil ke aplikasi: domains/12-whatsapp-service/spec.md §4.14.
const HTTP_URL_FORMAT = /^https?:\/\/\S+$/;

export type CallbackConfigResult =
    | { ok: true; url: string }
    | { ok: false; errorCode: 'callback_url_invalid' };

export function readCallbackConfig(
    env: Record<string, string | undefined>,
): CallbackConfigResult {
    const url = env.WHATSAPP_CALLBACK_URL ?? '';

    if (!HTTP_URL_FORMAT.test(url) || !URL.canParse(url)) {
        return { ok: false, errorCode: 'callback_url_invalid' };
    }

    const { username, password } = new URL(url);

    return username === '' && password === ''
        ? { ok: true, url }
        : { ok: false, errorCode: 'callback_url_invalid' };
}
