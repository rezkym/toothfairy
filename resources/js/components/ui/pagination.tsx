import { Link } from "@inertiajs/react"
import * as React from "react"

import { Button } from "@/components/ui/button"
import { cn } from "@/lib/utils"

type PaginationMeta = {
  /**
   * Halaman yang tampil (mulai 1); `pageIndex` TanStack = `current_page - 1`. Selalu dikirim Laravel; opsional hanya
   * agar objek `meta` lama (tanpa kolom ini) tetap sah, dengan cadangan halaman 1.
   */
  current_page?: number
  last_page: number
  /** Baris per halaman yang dipakai server (`ListPagination`); `pageSize` TanStack. Cadangan: `DEFAULT_PAGE_SIZE`. */
  per_page?: number
  from: number | null
  to: number | null
  total: number
}

type PaginationLinks = {
  prev: string | null
  next: string | null
}

type PaginationProps = React.ComponentProps<"nav"> & {
  /** `meta` paginator Resource Laravel, atau objek `pagination` yang berisi kolom ini. */
  meta: PaginationMeta
  /** Tautan dari server (`withQueryString`), sehingga filter lain ikut terbawa. */
  links: PaginationLinks
  /** `aria-label` nav, mis. "Halaman daftar pengguna". */
  label: string
}

const PAGE_BUTTON_CLASS = "flex-1 md:flex-none"

function PaginationLink({
  href,
  children,
}: {
  href: string | null
  children: string
}) {
  if (href === null) {
    return (
      <Button
        type="button"
        variant="outline"
        disabled
        aria-disabled="true"
        className={PAGE_BUTTON_CLASS}
      >
        {children}
      </Button>
    )
  }

  return (
    <Button asChild variant="outline" className={PAGE_BUTTON_CLASS}>
      <Link href={href} preserveScroll>
        {children}
      </Link>
    </Button>
  )
}

/**
 * Paginasi di bawah daftar (design/04 §7.1): rentang "1–20 dari 32" dan
 * Sebelumnya/Berikutnya; hanya tampil bila lebih dari satu halaman (termasuk
 * halaman di luar batas, rentang "0 dari {total}").
 */
function Pagination({
  meta,
  links,
  label,
  className,
  ...props
}: PaginationProps) {
  const { last_page: lastPage, from, to, total } = meta

  if (lastPage <= 1) {
    return null
  }

  // Halaman di luar batas (mis. ?page=99): Laravel mengirim from/to null; tetap
  // tampil agar ada tautan keluar (D-273).
  const range = from === null || to === null ? "0" : `${from}–${to}`

  return (
    <nav
      data-slot="pagination"
      aria-label={label}
      className={cn(
        "flex flex-col gap-3 pt-2 md:flex-row md:items-center md:justify-between",
        className
      )}
      {...props}
    >
      <p
        data-slot="pagination-range"
        className="text-sm text-muted-foreground tabular-nums"
      >
        {range} dari {total}
      </p>
      <div className="flex gap-2">
        <PaginationLink href={links.prev}>
          Sebelumnya
        </PaginationLink>
        <PaginationLink href={links.next}>
          Berikutnya
        </PaginationLink>
      </div>
    </nav>
  )
}

export { Pagination, type PaginationLinks, type PaginationMeta }
