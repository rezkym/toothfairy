/** Kuota awal dan batas maksimal satu cabang untuk form petugas (domains/03-schedule-sessions/backend.md, D-626). */
export type BranchQuota = {
    branch_id: number;
    initial_capacity: number;
    max_capacity: number;
};
