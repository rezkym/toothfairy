import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

// Satu varian responsif (design/03 §6, D-255): ponsel = daftar baris dua baris
// (grid), mulai 768px = tabel. Tanpa pembungkus overflow: halaman tidak pernah
// bergulir horizontal. Penempatan sel di grid ponsel (col-start/row-start)
// ditentukan pemanggil lewat className.

const tableRowVariants = cva("", {
  variants: {
    variant: {
      body: "grid min-h-16 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0",
      head: "md:table-row",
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
    <table
      data-slot="table"
      className={cn("block w-full text-sm md:table", className)}
      {...props}
    />
  )
}

function TableHeader({ className, ...props }: React.ComponentProps<"thead">) {
  return (
    <thead
      data-slot="table-header"
      className={cn(
        "sr-only md:not-sr-only md:table-header-group",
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
      className={cn("block md:table-row-group", className)}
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
        "h-10 px-2 text-left font-medium text-muted-foreground lg:px-3",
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
        "md:table-cell md:h-12 md:px-2 md:py-3 md:align-middle lg:px-3",
        className
      )}
      {...props}
    />
  )
}

export {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
}
