import type { ArchLayer } from '@/components/odontogram/odontogram-arch';
import { PillRadioGroup } from '@/components/odontogram/odontogram-pills';

type ViewValue = 'overview' | 'probing';

const VIEWS: { value: ViewValue; label: string }[] = [
    { value: 'overview', label: 'Ringkasan' },
    { value: 'probing', label: 'Pemeriksaan Periodontal' },
];

const LAYERS: { value: ArchLayer; label: string }[] = [
    { value: 'dental', label: 'Dental' },
    { value: 'perio', label: 'Perio' },
    { value: 'all', label: 'Semua' },
];

/** Bar atas grafik: pil tampilan (Ringkasan | Pemeriksaan Periodontal) dan pil lapisan (Dental | Perio | Semua). */
export function OdontogramViewBar({
    probing,
    layer,
    onProbingChange,
    onLayerChange,
}: {
    probing: boolean;
    layer: ArchLayer;
    onProbingChange: (probing: boolean) => void;
    onLayerChange: (layer: ArchLayer) => void;
}) {
    return (
        <div className="odo-toolbar flex flex-wrap items-center gap-2 md:flex-nowrap">
            <PillRadioGroup
                label="Tampilan grafik"
                name="odontogram-view"
                testId="odontogram-view"
                value={probing ? 'probing' : 'overview'}
                options={VIEWS}
                onChange={(value) => onProbingChange(value === 'probing')}
            />
            <PillRadioGroup
                label="Lapisan grafik"
                name="odontogram-layer"
                testId="odontogram-layer"
                value={layer}
                options={LAYERS}
                onChange={onLayerChange}
                className="ml-auto md:pl-4"
            />
        </div>
    );
}
