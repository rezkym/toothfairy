import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Block = { type: 'paragraph' | 'list'; lines: string[] };

const LIST_ITEM = /^\d+\.\s+/;

/**
 * Isi teks persetujuan berformat Markdown sederhana (domains/11-admin-settings/data.md §1, D-59): paragraf,
 * daftar bernomor, dan **tebal**. Semua teks dirender sebagai node React, jadi HTML
 * mentah tampil apa adanya dan tidak pernah dijalankan.
 */
export default function ConsentTextBody({
    body,
    className,
}: {
    body: string;
    className?: string;
}) {
    return (
        <div className={cn('flex flex-col gap-3', className)}>
            {toBlocks(body).map((block, index) =>
                block.type === 'list' ? (
                    <ol
                        key={index}
                        className="flex list-decimal flex-col gap-2 pl-6"
                    >
                        {block.lines.map((line, itemIndex) => (
                            <li key={itemIndex}>
                                {renderInline(line.replace(LIST_ITEM, ''))}
                            </li>
                        ))}
                    </ol>
                ) : (
                    <p key={index}>{renderInline(block.lines.join(' '))}</p>
                ),
            )}
        </div>
    );
}

function toBlocks(body: string): Block[] {
    const blocks: Block[] = [];

    for (const rawLine of body.split(/\r?\n/)) {
        const line = rawLine.trim();

        if (line === '') {
            blocks.push({ type: 'paragraph', lines: [] });
            continue;
        }

        const type = LIST_ITEM.test(line) ? 'list' : 'paragraph';
        const last = blocks.at(-1);

        if (last && last.type === type && last.lines.length > 0) {
            last.lines.push(line);
        } else if (last && last.lines.length === 0) {
            last.type = type;
            last.lines.push(line);
        } else {
            blocks.push({ type, lines: [line] });
        }
    }

    return blocks.filter((block) => block.lines.length > 0);
}

function renderInline(text: string): ReactNode[] {
    return text
        .split(/\*\*(.+?)\*\*/)
        .map((part, index) =>
            index % 2 === 1 ? <strong key={index}>{part}</strong> : part,
        )
        .filter((part) => part !== '');
}
