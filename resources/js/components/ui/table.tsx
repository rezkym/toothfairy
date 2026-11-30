import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

// Satu varian responsif (design/03 §6, D-255): ponsel = daftar baris dua baris
// (grid), mulai 768px = tabel. Bergaris (D-273): bingkai bersudut membulat,
// judul berlatar halus, garis antar baris, tanpa garis tegak. Bingkai menjadi
// kontainer gulir sendiri (bukan overflow-hidden, agar kolom menempel di
// tabel laporan tetap bekerja) dan halaman tidak pernah bergulir horizontal.
// Penempatan sel di grid ponsel (col-start/row-start) ditentukan pemanggil
// lewat className.

const tableRowVariants = cva("", {
  variants: {
    variant: {
      body: "grid min-h-16 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 border-b border-table-border px-2 py-3 hover:bg-accent md:table-row md:px-0 md:py-0",
      head: "md:table-row md:border-b md:border-table-border",
      empty: "block md:table-row",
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

function Table({ className, ...props }: React.ComponentProps<"table">) {
  return (
    <div
      data-slot="table-frame"
      className="overflow-x-auto rounded-lg border border-table-border"
    >
      <table
        data-slot="table"
        className={cn("block w-full text-sm md:table", className)}
        {...props}
      />
    </div>
  )
}

function TableHeader({ className, ...props }: React.ComponentProps<"thead">) {
  return (
    <thead
      data-slot="table-header"
      className={cn(
        "sr-only md:not-sr-only md:table-header-group md:bg-muted",
        className
      )}
      {...props}
    />
  )
}

function TableBody({ className, ...props }: React.ComponentProps<"tbody">) {
  return (
    <tbody
      data-slot="table-body"
      className={cn(
        "block md:table-row-group [&>tr:last-child]:border-b-0",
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
  return (
    <tr
      data-slot="table-row"
      className={cn(tableRowVariants({ variant, interactive }), className)}
      {...props}
    />
  )
}

function TableHead({
  className,
  scope = "col",
  ...props
}: React.ComponentProps<"th">) {
  return (
    <th
      data-slot="table-head"
      scope={scope}
      className={cn(
        "h-10 px-2 text-left font-medium text-muted-foreground md:first:pl-3 lg:px-3",
        className
      )}
      {...props}
    />
  )
}

function TableCell({ className, ...props }: React.ComponentProps<"td">) {
  return (
    <td
      data-slot="table-cell"
      className={cn(
        "md:table-cell md:h-12 md:px-2 md:py-3 md:align-middle md:first:pl-3 lg:px-3",
        className
      )}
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
  return (
    <TableRow variant="empty">
      <TableCell
        data-slot="table-empty"
        colSpan={columnCount}
        className={cn(
          "col-span-full px-3 py-8 text-center text-muted-foreground max-md:block",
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
