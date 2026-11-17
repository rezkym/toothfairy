# Catatan jalur M10 [D-243]

Diisi **hanya** oleh worker jalur M10, satu bagian per microtask, segera setelah microtask itu di-merge ke branch jalur `feature-m10`. Isinya dituangkan ke dokumen bersama saat microtask penyelarasan dokumen (lihat [`../README.md`](../README.md) §5A).

Format satu bagian:

```markdown
## MT-Txx.x-xx — <judul>

- **Branch / commit:** <branch microtask>, <hash merge ke feature-m10>
- **Test merah lebih dulu:** <file test + ringkasan gagal awal>
- **F2:** <perintah dan hasil, jumlah test sebelum → sesudah, lokasi log>
- **Test lama yang harapannya berubah:** <file:baris, "lama → baru", dasar D-xx> (atau "tidak ada")
- **Kebutuhan perubahan dokumen bersama:** <dokumen §bagian: isi singkat> (atau "tidak ada")
- **Catatan lain untuk orchestrator:** <...>
```

---
