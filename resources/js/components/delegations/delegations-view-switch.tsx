import type { Query } from '@/components/data-table/data-table-query';
import {
    ListViewSwitch,
    readListView,
} from '@/components/data-table/list-view-switch';
import type { ListViewConfig } from '@/components/data-table/list-view-switch';
import {
    DELEGATION_VIEW_KEY,
    type DelegationsView,
} from '@/components/delegations/delegation-options';
import { index } from '@/routes/staff/delegations';

const CONFIG: ListViewConfig<DelegationsView> = {
    key: DELEGATION_VIEW_KEY,
    first: 'delegasi',
    second: 'permintaan',
};

/** Daftar yang berlaku menurut URL; nilai `tab` yang tidak dikenal = Delegasi. */
export function readDelegationsView(query: Query): DelegationsView {
    return readListView(query, CONFIG);
}

/**
 * Segmen "Delegasi (n) | Permintaan (n)" di bawah bar cari, hanya di ponsel (<768px, D-332): memilih satu daftar yang tampil
 * (`?tab=permintaan`; Delegasi tanpa kunci). `n` = `meta.total` masing-masing daftar (ikut hasil cari).
 */
export function DelegationsViewSwitch({
    delegationsTotal,
    requestsTotal,
}: {
    delegationsTotal: number;
    requestsTotal: number;
}) {
    return (
        <ListViewSwitch
            url={index().url}
            config={CONFIG}
            testId="delegations-view-switch"
            options={[
                {
                    value: 'delegasi',
                    label: `Delegasi (${delegationsTotal})`,
                    testId: 'delegations-view-delegasi',
                },
                {
                    value: 'permintaan',
                    label: `Permintaan (${requestsTotal})`,
                    testId: 'delegations-view-permintaan',
                },
            ]}
        />
    );
}
