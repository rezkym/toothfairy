import * as React from "react"

import { cn } from "@/lib/utils"

// Pembungkus navigasi shadcn (new-york v4, MIT) untuk tombol paginasi Data Table.
function Pagination({ className, ...props }: React.ComponentProps<"nav">) {
  return (
    <nav
      data-slot="pagination"
      className={cn("mx-auto flex w-full justify-center", className)}
      {...props}
    />
  )
}

export { Pagination }
