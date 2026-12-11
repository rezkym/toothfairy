import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { useTableLayout } from "@/components/ui/table-layout"
import { cn } from "@/lib/utils"

// Satu varian responsif (design/03-layout-navigation.md §6, D-255): ponsel = daftar baris dua baris
// (grid), mulai 768px = tabel. Opt-in D-330: layout "container" mengganti
// patokan "mulai 768px" (lebar layar) menjadi "mulai lebar kolom 35rem" (varian
// container `@table:`, token `--container-table`; `ui/table-layout`); kelas
// viewport tidak berubah. Bergaris (D-273): bingkai bersudut membulat,
// judul berlatar halus, garis antar baris, tanpa garis tegak. Bingkai menjadi
// kontainer gulir sendiri (bukan overflow-hidden, agar kolom menempel di
// tabel laporan tetap bekerja) dan halaman tidak pernah bergulir horizontal.
// Penempatan sel di grid ponsel (col-start/row-start) ditentukan pemanggil
// lewat className.

const tableRowVariants = cva("", {
  variants: {
    variant: {
      body: "grid min-h-16 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 border-b border-table-border px-2 py-3 hover:bg-accent",
      head: "",
      empty: "block",
    },
    interactive: {
      true: "cursor-pointer",
      false: "",
    },
  },
  defaultVariants: {
    variant: "body",
    interactive: false,
  },
})

// Kelas yang bergantung pada patokan lebar, tiap layout satu set literal utuh
// (Tailwind memindai string, bukan hasil rakitan nama kelas).
const TABLE_LAYOUT_CLASS = {
  viewport: {
    table: "md:table",
    header: "md:not-sr-only md:table-header-group md:bg-muted",
    body: "md:table-row-group",
    row: {
      body: "md:table-row md:px-0 md:py-0",
      head: "md:table-row md:border-b md:border-table-border",
      empty: "md:table-row",
    },
    head: "md:first:pl-3 lg:px-3",
    cell: "md:table-cell md:h-12 md:px-2 md:py-3 md:align-middle md:first:pl-3 lg:px-3",
    empty: "max-md:block",
  },
  container: {
    table: "@table:table",
    header: "@table:not-sr-only @table:table-header-group @table:bg-muted",
    body: "@table:table-row-group",
    row: {
      body: "@table:table-row @table:px-0 @table:py-0",
      head: "@table:table-row @table:border-b @table:border-table-border",
      empty: "@table:table-row",
    },
    head: "@table:first:pl-3",
    cell: "@table:table-cell @table:h-12 @table:px-2 @table:py-3 @table:align-middle @table:first:pl-3",
    empty: "@max-table:block",
  },
} as const

function Table({ className, ...props }: React.ComponentProps<"table">) {
  const layout = TABLE_LAYOUT_CLASS[useTableLayout()]

  return (
    <div
      data-slot="table-frame"
      className="overflow-x-auto rounded-lg border border-table-border"
    >
      <table
        data-slot="table"
        className={cn("block w-full text-sm", layout.table, className)}
        {...props}
      />
    </div>
  )
}

function TableHeader({ className, ...props }: React.ComponentProps<"thead">) {
  const layout = TABLE_LAYOUT_CLASS[useTableLayout()]

  return (
    <thead
      data-slot="table-header"
      className={cn("sr-only", layout.header, className)}
      {...props}
    />
  )
}

function TableBody({ className, ...props }: React.ComponentProps<"tbody">) {
  const layout = TABLE_LAYOUT_CLASS[useTableLayout()]

  return (
    <tbody
      data-slot="table-body"
      className={cn(
        "block",
        layout.body,
        "[&>tr:last-child]:border-b-0",
        className
      )}
      {...props}
    />
  )
}

function TableRow({
  className,
  variant,
  interactive,
  ...props
}: React.ComponentProps<"tr"> & VariantProps<typeof tableRowVariants>) {
  const layout = TABLE_LAYOUT_CLASS[useTableLayout()]

  return (
    <tr
      data-slot="table-row"
      className={cn(
        tableRowVariants({ variant, interactive }),
        layout.row[variant ?? "body"],
        className
      )}
      {...props}
    />
  )
}

function TableHead({
  className,
  scope = "col",
  ...props
}: React.ComponentProps<"th">) {
  const layout = TABLE_LAYOUT_CLASS[useTableLayout()]

  return (
    <th
      data-slot="table-head"
      scope={scope}
      className={cn(
        "h-10 px-2 text-left font-medium text-muted-foreground",
        layout.head,
        className
      )}
      {...props}
    />
  )
}

function TableCell({ className, ...props }: React.ComponentProps<"td">) {
  const layout = TABLE_LAYOUT_CLASS[useTableLayout()]

  return (
    <td
      data-slot="table-cell"
      className={cn(layout.cell, className)}
      {...props}
    />
  )
}

// Baris kosong (D-273): tabel tidak hilang; satu sel menjangkau semua kolom
// (colSpan di tabel, col-span-full di grid ponsel) dan isinya milik halaman.
// Di ponsel sel menjadi blok selebar bingkai (max-md:block): sel tabel di dalam
// baris blok membentuk tabel anonim selebar isinya sehingga pesan tampak
// bergeser ke kiri, bukan di tengah (D-290 (2)).
function TableEmpty({
  columnCount,
  className,
  ...props
}: React.ComponentProps<"td"> & { columnCount: number }) {
  const layout = TABLE_LAYOUT_CLASS[useTableLayout()]

  return (
    <TableRow variant="empty">
      <TableCell
        data-slot="table-empty"
        colSpan={columnCount}
        className={cn(
          "col-span-full px-3 py-8 text-center text-muted-foreground",
          layout.empty,
          className
        )}
        {...props}
      />
    </TableRow>
  )
}

export {
  Table,
  TableBody,
  TableCell,
  TableEmpty,
  TableHead,
  TableHeader,
  TableRow,
}
