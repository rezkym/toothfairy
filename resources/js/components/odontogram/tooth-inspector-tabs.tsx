import type { ReactNode } from 'react';

import { AnimatedHeight } from '@/components/odontogram/animated-height';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

export type InspectorTab = 'condition' | 'history';

/**
 * Tab panel kanan layar detail gigi (design/03-layout-navigation-tab.md §7). "Kondisi" tetap terpasang saat tidak aktif
 * agar isian, tingkat panel, dan catatan yang sedang diketik tidak hilang; "Riwayat" baru dipasang saat dibuka.
 */
export function ToothInspectorTabs({
    tooth,
    tab,
    onTabChange,
    condition,
    history,
}: {
    tooth: number;
    tab: InspectorTab;
    onTabChange: (tab: InspectorTab) => void;
    condition: ReactNode;
    history: ReactNode;
}) {
    return (
        <Tabs
            value={tab}
            onValueChange={(value) => onTabChange(value as InspectorTab)}
        >
            <TabsList aria-label={`Bagian gigi ${tooth}`}>
                <TabsTrigger value="condition">Kondisi</TabsTrigger>
                <TabsTrigger value="history">Riwayat</TabsTrigger>
            </TabsList>
            <AnimatedHeight>
                <TabsContent
                    value="condition"
                    forceMount
                    hidden={tab !== 'condition'}
                >
                    {condition}
                </TabsContent>
                <TabsContent value="history" tabIndex={0}>
                    {history}
                </TabsContent>
            </AnimatedHeight>
        </Tabs>
    );
}
