import { Fragment } from 'react';

/** Label yang boleh pindah baris setelah "/" ("Sehat/normal", "Bukal/Labial"); teks dan nama aksesibel tidak berubah. */
export function BreakableLabel({ text }: { text: string }) {
    return text.split('/').map((part, index) => (
        <Fragment key={part}>
            {index > 0 && (
                <>
                    /<wbr />
                </>
            )}
            {part}
        </Fragment>
    ));
}
