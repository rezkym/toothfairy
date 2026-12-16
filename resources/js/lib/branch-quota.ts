import type { BranchQuota } from '@/types';

/** Kuota cabang pilihan form petugas, atau undefined bila cabang belum dipilih atau di luar lingkup (D-626). */
export function quotaOfBranch(
    quotas: BranchQuota[],
    branchId: number | null | undefined,
): BranchQuota | undefined {
    return quotas.find((quota) => quota.branch_id === branchId);
}

/** Teks bantu batas maksimal kuota cabang di semua form kuota petugas (domains/03-schedule-sessions/ui.md §2, D-626). */
export function maxCapacityHelp(max: number): string {
    return `Maksimal ${max} pasien per sesi di cabang ini.`;
}
