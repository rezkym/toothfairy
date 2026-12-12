import * as React from "react"

import { cn } from "@/lib/utils"

/**
 * Isian teks panjang (design/04-components/01-buttons-forms.md §3, D-168): shadcn standar dengan token yang sama dengan `ui/input` — latar putih,
 * border `--input`, radius kontrol, teks 16px, placeholder `--placeholder`, fokus outline D-114, galat border danger.
 */
function Textarea({ className, ...props }: React.ComponentProps<"textarea">) {
  return (
    <textarea
      data-slot="textarea"
      className={cn(
        "border-input bg-card placeholder:text-placeholder flex min-h-24 w-full min-w-0 rounded-lg border px-3 py-2 text-base outline-none disabled:cursor-not-allowed disabled:bg-muted",
        "focus-visible:border-ring focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring",
        "aria-invalid:border-destructive",
        className
      )}
      {...props}
    />
  )
}

export { Textarea }
