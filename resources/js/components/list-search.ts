/** Panjang maksimum kolom cari daftar admin dan operasional; sama dengan `SearchListRequest::MAX_LENGTH`. */
export const LIST_SEARCH_MAX_LENGTH = 100;

/** Panjang maksimum kolom cari pasien, riwayat, dan kontrol; sama dengan `PatientSearchListRequest::MAX_LENGTH`. */
export const PATIENT_LIST_SEARCH_MAX_LENGTH = 150;

/** Panjang minimum kata cari pasien, riwayat, dan kontrol; sama dengan `PatientSearchListRequest::MIN_LENGTH`. */
export const PATIENT_LIST_SEARCH_MIN_LENGTH = 2;

/** Jeda setelah berhenti mengetik sebelum kata cari dikirim ke server (cari otomatis). */
export const LIST_SEARCH_DEBOUNCE_MS = 300;
