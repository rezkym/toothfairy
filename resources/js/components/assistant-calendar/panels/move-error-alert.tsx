import { router } from '@inertiajs/react';

import { MoveAlternatives } from '@/components/assistant-calendar/panels/move-alternatives';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import type { MoveProblem } from '@/components/assistant-calendar/panels/use-move-submit';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import type {
    CalendarSession,
    CalendarWalkInAlternative,
} from '@/types/assistant-calendar';

/** Galat kiriman dialog Pindahkan di tempat (DESIGN aturan 8): pesan, "Muat ulang" bila antrean berubah, sesi alternatif DL-42. */
export function MoveErrorAlert({
    problem,
    origin,
    onSelectAlternative,
}: {
    problem: MoveProblem;
    origin: CalendarSession;
    onSelectAlternative: (alternative: CalendarWalkInAlternative) => void;
}) {
    return (
        <Alert variant="danger" data-test="move-error">
            <AlertDescription className="flex flex-col gap-2">
                <p>{problem.message}</p>
                {problem.reload && (
                    <Button
                        type="button"
                        variant="outline"
                        className="self-start bg-card"
                        onClick={() => router.reload()}
                    >
                        {PANEL_TEXT.move.reload}
                    </Button>
                )}
                {problem.alternatives !== null &&
                    problem.alternatives.length > 0 && (
                        <MoveAlternatives
                            alternatives={problem.alternatives}
                            origin={origin}
                            onSelect={onSelectAlternative}
                        />
                    )}
            </AlertDescription>
        </Alert>
    );
}
