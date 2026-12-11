import { useSyncExternalStore } from 'react';

// Ponsel (<768px, design/02-design-tokens.md §11): sheet penuh layar dari bawah (design/04-components/05-overlays-feedback.md §2).
const PHONE_QUERY = '(max-width: 767px)';

function subscribePhone(callback: () => void) {
    const mql = window.matchMedia(PHONE_QUERY);
    mql.addEventListener('change', callback);

    return () => mql.removeEventListener('change', callback);
}

export function useIsPhone(): boolean {
    return useSyncExternalStore(
        subscribePhone,
        () => window.matchMedia(PHONE_QUERY).matches,
        () => false,
    );
}
