import { ChevronLeftIcon, ChevronRightIcon, MoreHorizontalIcon } from "lucide-react"
import * as React from "react"

import { buttonVariants, type Button } from "@/components/ui/button"
import { cn } from "@/lib/utils"

/**
 * Pagination shadcn (new-york v4, MIT). Penyesuaian proyek: teks Indonesia; `PaginationLink` berupa `<button>` (halaman
 * diganti lewat TanStack Table, bukan `href`); ukuran mengikuti `Button` (44px ponsel, 40px mulai 768px, design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal).
 * Paginasi Data Table (D-304) hanya memakai `Pagination` (elemen `<nav>`, kelas tengahnya ditimpa) dan `Button`; bagian
 * primitif lain (`PaginationContent`, `PaginationLink`, dst.) tetap tersedia sebagai primitif shadcn:
 * `components/data-table/data-table-pagination.tsx`.
 */
function Pagination({ className, ...props }: React.ComponentProps<"nav">) {
  return (
    <nav
      data-slot="pagination"
      className={cn("mx-auto flex w-full justify-center", className)}
      {...props}
    />
  )
}

function PaginationContent({
  className,
  ...props
}: React.ComponentProps<"ul">) {
  return (
    <ul
      data-slot="pagination-content"
      className={cn("flex flex-row items-center gap-1", className)}
      {...props}
    />
  )
}

function PaginationItem({ ...props }: React.ComponentProps<"li">) {
  return <li data-slot="pagination-item" {...props} />
}

type PaginationLinkProps = {
  isActive?: boolean
} & Pick<React.ComponentProps<typeof Button>, "size"> &
  React.ComponentProps<"button">

function PaginationLink({
  className,
  isActive,
  size = "icon",
  ...props
}: PaginationLinkProps) {
  const variant = isActive ? "outline" : "ghost"

  return (
    <button
      type="button"
      aria-current={isActive ? "page" : undefined}
      data-slot="pagination-link"
      data-variant={variant}
      data-active={isActive}
      className={cn(
        buttonVariants({
          variant,
          size,
        }),
        "tabular-nums",
        className
      )}
      {...props}
    />
  )
}

function PaginationPrevious({
  className,
  ...props
}: React.ComponentProps<typeof PaginationLink>) {
  return (
    <PaginationLink
      aria-label="Ke halaman sebelumnya"
      size="default"
      className={cn("min-w-11 gap-1 px-2.5 sm:pl-2.5 md:min-w-10", className)}
      {...props}
    >
      <ChevronLeftIcon aria-hidden />
      <span className="hidden sm:block">Sebelumnya</span>
    </PaginationLink>
  )
}

function PaginationNext({
  className,
  ...props
}: React.ComponentProps<typeof PaginationLink>) {
  return (
    <PaginationLink
      aria-label="Ke halaman berikutnya"
      size="default"
      className={cn("min-w-11 gap-1 px-2.5 sm:pr-2.5 md:min-w-10", className)}
      {...props}
    >
      <span className="hidden sm:block">Berikutnya</span>
      <ChevronRightIcon aria-hidden />
    </PaginationLink>
  )
}

function PaginationEllipsis({
  className,
  ...props
}: React.ComponentProps<"span">) {
  return (
    <span
      data-slot="pagination-ellipsis"
      className={cn("flex size-11 items-center justify-center md:size-10", className)}
      {...props}
    >
      <MoreHorizontalIcon aria-hidden className="size-4" />
      <span className="sr-only">Halaman lainnya</span>
    </span>
  )
}

export {
  Pagination,
  PaginationContent,
  PaginationEllipsis,
  PaginationItem,
  PaginationLink,
  PaginationNext,
  PaginationPrevious,
}
