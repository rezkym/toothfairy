import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';

import { CONTROL_SIZE } from '@/components/form-sheet';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    formatDayOfMonth,
    formatMonthYear,
    formatWeekdayShort,
} from '@/lib/format-date';
import { cn } from '@/lib/utils';

/** Satu hari dalam horizon, bentuk `dates` kontrak jadwal publik [D-105]. */
export type DateStripDate = {
    date: string;
    has_sessions: boolean;
    remaining_capacity: number;
};

/** Batas kalender inklusif `bookingWindow` [D-105]; `min_date` adalah hari ini di zona cabang. */
export type BookingWindow = {
    min_date: string;
    max_date: string;
    branch_timezone: string;
    /** Batas pendaftaran dalam bulan = `config('clinic.booking_horizon_months')` [D-278 butir 2]. */
    horizon_months: number;
};

type DateStripProps = {
    dates: DateStripDate[];
    bookingWindow: BookingWindow;
    /** Tanggal terpilih `Y-m-d`. */
    value: string;
    onChange: (date: string) => void;
};

const VISIBLE_CARDS = 7;

/**
 * Strip tanggal (domains/04-booking/ui.md §3.1): tujuh kartu, panah geser tujuh hari, pemilih bulan, `radiogroup`.
 * `dates` memuat satu entri per hari berurutan dalam horizon, jadi jendela dipegang sebagai indeks awal.
 */
export function DateStrip({
    dates,
    bookingWindow,
    value,
    onChange,
}: DateStripProps) {
    const monthId = useId();
    const helpId = useId();
    const cardRefs = useRef(new Map<string, HTMLButtonElement>());
    const pendingFocus = useRef<string | null>(null);

    const lastStart = Math.max(0, dates.length - VISIBLE_CARDS);
    const clampStart = (index: number) =>
        Math.min(Math.max(index, 0), lastStart);

    // Jendela awal: dari hari pertama horizon bila tanggal terpilih ada di tujuh hari pertama, selain itu mulai dari tanggal terpilih.
    const startFor = (index: number) =>
        index < VISIBLE_CARDS ? 0 : clampStart(index);

    const [start, setStart] = useState(() =>
        startFor(dates.findIndex((day) => day.date === value)),
    );
    const [previousValue, setPreviousValue] = useState(value);

    // Tanggal terpilih berubah dari luar jendela (mis. default server): jendela mengikuti.
    if (value !== previousValue) {
        setPreviousValue(value);
        const index = dates.findIndex((day) => day.date === value);

        if (index < start || index >= start + VISIBLE_CARDS) {
            setStart(startFor(index));
        }
    }

    useEffect(() => {
        if (pendingFocus.current) {
            cardRefs.current.get(pendingFocus.current)?.focus();
            pendingFocus.current = null;
        }
    });

    if (dates.length === 0) {
        return null;
    }

    const visible = dates.slice(start, start + VISIBLE_CARDS);
    const atEnd = visible[visible.length - 1].date >= bookingWindow.max_date;
    const tabbable =
        visible.find((day) => day.date === value && day.has_sessions) ??
        visible.find((day) => day.has_sessions);

    const months = [...new Set(dates.map((day) => day.date.slice(0, 7)))];

    function selectNeighbour(from: string, step: 1 | -1) {
        let index = dates.findIndex((day) => day.date === from) + step;

        while (index >= 0 && index < dates.length) {
            if (dates[index].has_sessions) {
                break;
            }
            index += step;
        }

        if (index < 0 || index >= dates.length) {
            return;
        }

        const target = dates[index].date;

        if (index < start) {
            setStart(clampStart(index - (VISIBLE_CARDS - 1)));
        } else if (index >= start + VISIBLE_CARDS) {
            setStart(clampStart(index));
        }

        const element = cardRefs.current.get(target);

        if (element) {
            element.focus();
        } else {
            pendingFocus.current = target;
        }

        onChange(target);
    }

    function handleKeyDown(event: KeyboardEvent, date: string) {
        if (event.key === 'ArrowRight') {
            event.preventDefault();
            selectNeighbour(date, 1);
        } else if (event.key === 'ArrowLeft') {
            event.preventDefault();
            selectNeighbour(date, -1);
        }
    }

    return (
        <div className="flex flex-col gap-3">
            <div className="flex items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    className="size-11 shrink-0 md:size-10"
                    aria-label="Pekan sebelumnya"
                    disabled={start === 0}
                    onClick={() => setStart(clampStart(start - VISIBLE_CARDS))}
                >
                    <ChevronLeft aria-hidden="true" />
                </Button>

                <div className="min-w-0 flex-1 overflow-x-auto p-1">
                    <div
                        role="radiogroup"
                        aria-label="Pilih tanggal"
                        className="flex w-max min-w-full justify-between gap-2"
                    >
                        {visible.map((day) => (
                            <DateCard
                                key={day.date}
                                day={day}
                                today={day.date === bookingWindow.min_date}
                                selected={day.date === value}
                                tabbable={tabbable?.date === day.date}
                                buttonRef={(element) => {
                                    if (element) {
                                        cardRefs.current.set(day.date, element);
                                    } else {
                                        cardRefs.current.delete(day.date);
                                    }
                                }}
                                onSelect={() => onChange(day.date)}
                                onKeyDown={(event) =>
                                    handleKeyDown(event, day.date)
                                }
                            />
                        ))}
                    </div>
                </div>

                <Button
                    type="button"
                    variant="outline"
                    className="size-11 shrink-0 md:size-10"
                    aria-label="Pekan berikutnya"
                    aria-describedby={atEnd ? helpId : undefined}
                    disabled={atEnd}
                    onClick={() => setStart(clampStart(start + VISIBLE_CARDS))}
                >
                    <ChevronRight aria-hidden="true" />
                </Button>
            </div>

            {atEnd && (
                <p id={helpId} className="text-sm text-muted-foreground">
                    {`Pendaftaran paling jauh ${bookingWindow.horizon_months} bulan ke depan`}
                </p>
            )}

            <div className="flex items-center gap-2">
                <Label htmlFor={monthId}>Bulan</Label>
                <Select
                    value={visible[0].date.slice(0, 7)}
                    onValueChange={(month) =>
                        setStart(
                            clampStart(
                                dates.findIndex((day) =>
                                    day.date.startsWith(month),
                                ),
                            ),
                        )
                    }
                >
                    <SelectTrigger
                        id={monthId}
                        className={cn(CONTROL_SIZE, 'w-48 bg-card')}
                    >
                        <SelectValue>
                            {formatMonthYear(visible[0].date)}
                        </SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        {months.map((month) => (
                            <SelectItem key={month} value={month}>
                                {formatMonthYear(`${month}-01`)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
        </div>
    );
}

type DateCardProps = {
    day: DateStripDate;
    today: boolean;
    selected: boolean;
    tabbable: boolean;
    buttonRef: (element: HTMLButtonElement | null) => void;
    onSelect: () => void;
    onKeyDown: (event: KeyboardEvent) => void;
};

function DateCard({
    day,
    today,
    selected,
    tabbable,
    buttonRef,
    onSelect,
    onKeyDown,
}: DateCardProps) {
    const unavailable = !day.has_sessions;

    return (
        <button
            ref={buttonRef}
            type="button"
            role="radio"
            aria-checked={selected}
            aria-disabled={unavailable || undefined}
            tabIndex={tabbable ? 0 : -1}
            onClick={unavailable ? undefined : onSelect}
            onKeyDown={onKeyDown}
            className={cn(
                'flex min-h-19 w-16 shrink-0 flex-col items-center justify-start rounded-2xl border px-1 py-2 text-center outline-none focus-visible:border-ring focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid',
                selected
                    ? 'border-primary bg-primary text-primary-foreground'
                    : unavailable
                      ? 'cursor-not-allowed border-border bg-muted text-muted-foreground'
                      : 'border-border bg-card hover:bg-accent',
            )}
        >
            <span
                className={cn(
                    'text-xs leading-4',
                    !selected && 'text-muted-foreground',
                )}
            >
                {formatWeekdayShort(day.date)}
            </span>
            {today ? (
                <span
                    role="img"
                    aria-label="Hari ini"
                    className="size-1.5 rounded-full bg-brand-pink"
                />
            ) : (
                <span aria-hidden="true" className="size-1.5" />
            )}
            <span
                data-slot="date-number"
                className="text-xl leading-7 font-semibold tabular-nums"
            >
                {formatDayOfMonth(day.date)}
            </span>
            <span
                className={cn(
                    'text-xs leading-4',
                    !selected && 'text-muted-foreground',
                )}
            >
                {availabilityText(day)}
            </span>
        </button>
    );
}

// domains/04-booking/ui.md §3.1: hanya tiga keterangan; hari bersesi tanpa sisa kuota disebut "Penuh" [D-106 butir 5].
function availabilityText(day: DateStripDate): string {
    if (!day.has_sessions) {
        return 'Tidak ada sesi';
    }

    return day.remaining_capacity > 0
        ? `${day.remaining_capacity} sisa`
        : 'Penuh';
}
