import { router, usePage } from '@inertiajs/react';
import { DataTableFilterSelect } from '@/components/data-table/data-table-filter-select';
import {
    DEFAULT_QUERY_KEYS,
    filterQuery,
    parseQuery,
} from '@/components/data-table/data-table-query';
import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import { index } from '@/routes/admin/treatments';

const BRANCH_KEY = 'branch_id';

const FILTER_KEYS = [BRANCH_KEY];

/** Saringan cabang Superadmin (domains/06-clinical-records/ui.md §7.1): `branch_id` di URL, "Reset" bila tersaring. */
export function TreatmentFilters({
    branchId,
    branches,
}: {
    branchId: number | null;
    branches: { id: number; name: string }[];
}) {
    const { url, props } = usePage();

    return (
        <DataTableToolbar
            url={index.url()}
            data-test="treatment-filters"
            filterKeys={FILTER_KEYS}
            filters={
                <DataTableFilterSelect
                    id="treatment-branch-filter"
                    data-test="treatment-filter-branch"
                    label="Cabang"
                    allLabel="Semua cabang"
                    value={branchId === null ? null : String(branchId)}
                    options={branches.map((branch) => ({
                        value: String(branch.id),
                        label: branch.name,
                    }))}
                    error={props.errors.branch_id}
                    onChange={(next) =>
                        router.get(
                            index.url(),
                            filterQuery(
                                parseQuery(url),
                                [DEFAULT_QUERY_KEYS.page],
                                BRANCH_KEY,
                                next,
                            ),
                            { preserveScroll: true, preserveState: true },
                        )
                    }
                />
            }
        />
    );
}
