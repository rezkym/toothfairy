import { VIEW_KEY } from '@/components/assistants/assistant-options';
import type { AssistantsView } from '@/components/assistants/assistant-options';
import type { Query } from '@/components/data-table/data-table-query';
import {
    ListViewSwitch,
    listViewQuery,
    readListView,
} from '@/components/data-table/list-view-switch';
import type { ListViewConfig } from '@/components/data-table/list-view-switch';
import { index } from '@/routes/staff/assistants';

const CONFIG: ListViewConfig<AssistantsView> = {
    key: VIEW_KEY,
    first: 'asisten',
    second: 'undangan',
};

/** Daftar yang berlaku menurut URL; nilai `tab` yang tidak dikenal = Asisten. */
export function readView(query: Query): AssistantsView {
    return readListView(query, CONFIG);
}

/** Query setelah segmen berpindah: kunci `tab` hanya untuk Undangan, semua kunci lain (cari, urut, halaman) terbawa. */
export function viewQuery(query: Query, view: AssistantsView): Query {
    return listViewQuery(query, CONFIG, view);
}

/**
 * Segmen "Asisten (n) | Undangan (n)" di bawah bar cari, hanya di ponsel (<768px, D-330): memilih satu daftar yang tampil
 * (`?tab=undangan`); mekanismenya di `ListViewSwitch` (D-332). `n` = `meta.total` masing-masing daftar (ikut hasil cari).
 */
export function AssistantsViewSwitch({
    assistantsTotal,
    invitesTotal,
}: {
    assistantsTotal: number;
    invitesTotal: number;
}) {
    return (
        <ListViewSwitch
            url={index().url}
            config={CONFIG}
            testId="assistants-view-switch"
            options={[
                {
                    value: 'asisten',
                    label: `Asisten (${assistantsTotal})`,
                    testId: 'assistants-view-asisten',
                },
                {
                    value: 'undangan',
                    label: `Undangan (${invitesTotal})`,
                    testId: 'assistants-view-undangan',
                },
            ]}
        />
    );
}
