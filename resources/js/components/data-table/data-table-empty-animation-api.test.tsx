import { describe, expect, it, vi } from 'vite-plus/test';

// Tanpa mock `lottie-react`: penjaga salah API. Mock di `data-table.test.tsx` tidak akan mengeluh bila ekspor yang dipakai
// tidak ada (pernah terjadi: `default` pada lottie-react 3.x). Hanya `getContext` canvas yang diganti (khusus berkas ini),
// karena `lottie-web` menyentuh canvas saat dimuat dan jsdom tidak punya canvas.
describe('API lottie-react yang dipakai (D-305)', () => {
    it('LottieLight ada dan berupa komponen React (forwardRef/memo bertipe object, bukan function biasa)', async () => {
        vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({
            fillRect: () => undefined,
        } as unknown as CanvasRenderingContext2D);

        const actual =
            await vi.importActual<Record<string, unknown>>('lottie-react');
        const component = actual.LottieLight as { $$typeof?: symbol };

        expect(component).toBeDefined();
        expect(
            typeof component === 'function' ||
                typeof component?.$$typeof === 'symbol',
        ).toBe(true);
    });
});
