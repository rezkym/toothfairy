import * as React from "react"

type TableLayout = "viewport" | "container"

const TableLayoutContext = React.createContext<TableLayout>("viewport")

// Patokan lebar bentuk tabel (D-330). Bawaan "viewport": daftar dua baris di
// bawah layar 768px, tabel mulai 768px. "container": tabel mulai lebar kolom
// pembungkus `@container` 29rem (token `--container-table`, varian `@table:`);
// pembungkusnya dipasang pemanggil (`DataTable layout="container"`). Context
// dibaca `ui/table` dan bagian Data Table yang ikut menyesuaikan diri (judul
// kolom, "Urutkan menurut", baris atas, baris bawah paginasi).
function TableLayoutProvider({
  value,
  children,
}: {
  value: TableLayout
  children: React.ReactNode
}) {
  return (
    <TableLayoutContext.Provider value={value}>
      {children}
    </TableLayoutContext.Provider>
  )
}

function useTableLayout(): TableLayout {
  return React.useContext(TableLayoutContext)
}

export { TableLayoutProvider, useTableLayout }
export type { TableLayout }
