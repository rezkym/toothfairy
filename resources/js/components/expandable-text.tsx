import { useEffect, useId, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/**
 * Teks panjang di sel tabel/daftar (D-255): dipotong dua baris; tombol "Tampilkan selengkapnya" hanya muncul bila teks
 * benar-benar terpotong (diukur, karena lebar 390px dan 1440px berbeda). Teks lengkap selalu ada di DOM.
 * Tombol tidak boleh ikut menentukan lebar kolom (D-955): `w-0 min-w-full` membuat lebar intrinsiknya nol namun tetap
 * selebar kolom, sebab tombol yang muncul atau hilang mengubah lebar kolom dan hasil ukur terpotong, lalu tata letak berosilasi.
 */
export function ExpandableText({ children }: { children: string }) {
    const textId = useId();
    const textRef = useRef<HTMLParagraphElement>(null);
    const [expanded, setExpanded] = useState(false);
    const [truncated, setTruncated] = useState(false);

    useEffect(() => {
        const element = textRef.current;

        if (element === null || expanded) {
            return;
        }

        const measure = () =>
            setTruncated(element.scrollHeight > element.clientHeight);

        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(element);

        return () => observer.disconnect();
    }, [children, expanded]);

    return (
        <div>
            <p
                ref={textRef}
                id={textId}
                className={cn('break-words', !expanded && 'line-clamp-2')}
            >
                {children}
            </p>
            {(truncated || expanded) && (
                <Button
                    type="button"
                    variant="link"
                    className="w-0 min-w-full justify-start px-0 whitespace-normal"
                    aria-expanded={expanded}
                    aria-controls={textId}
                    onClick={() => setExpanded(!expanded)}
                >
                    {expanded
                        ? 'Tampilkan lebih sedikit'
                        : 'Tampilkan selengkapnya'}
                </Button>
            )}
        </div>
    );
}
