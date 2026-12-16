import { useSyncExternalStore } from 'react';

// Lebar `xl` Tailwind (≥1280px, design/02-design-tokens.md §11); pola sama dengan `useIsPhone`.
const XL_QUERY = '(min-width: 1280px)';

function subscribeXl(callback: () => void) {
    const mql = window.matchMedia(XL_QUERY);
    mql.addEventListener('change', callback);

    return () => mql.removeEventListener('change', callback);
}

export function useIsXl(): boolean {
    return useSyncExternalStore(
        subscribeXl,
        () => window.matchMedia(XL_QUERY).matches,
        () => false,
    );
}
