import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

const badgeVariants = cva(
  "inline-flex h-6 items-center justify-center rounded-full border px-2 text-xs font-medium w-fit whitespace-nowrap shrink-0 [&>svg]:size-3 gap-1 [&>svg]:pointer-events-none outline-none focus-visible:border-ring focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-invalid:border-destructive transition-[color,box-shadow] overflow-hidden",
  {
    variants: {
      variant: {
        default:
          "border-transparent bg-primary text-primary-foreground [a&]:hover:bg-primary/90",
        secondary:
          "border-transparent bg-secondary text-secondary-foreground [a&]:hover:bg-secondary/90",
        destructive:
          "border-transparent bg-destructive text-primary-foreground [a&]:hover:bg-destructive/90",
        outline:
          "text-foreground [a&]:hover:bg-accent [a&]:hover:text-accent-foreground",
      },
      // Latar / teks tiap tone = design/04-components/02-cards-alerts-badges.md §8.
      tone: {
        neutral: "border-transparent bg-muted text-neutral-foreground",
        info: "border-transparent bg-info-soft text-info-foreground",
        success: "border-transparent bg-success-soft text-success-foreground",
        warning: "border-transparent bg-warning-soft text-warning-foreground",
        danger: "border-transparent bg-danger-soft text-danger-foreground",
        brand: "border-transparent bg-primary-soft text-foreground",
        "brand-solid": "border-transparent bg-primary text-primary-foreground",
      },
    },
    defaultVariants: {
      variant: "default",
    },
  }
)

type BadgeTone = NonNullable<VariantProps<typeof badgeVariants>["tone"]>

function Badge({
  className,
  variant,
  tone,
  asChild = false,
  ...props
}: React.ComponentProps<"span"> &
  VariantProps<typeof badgeVariants> & { asChild?: boolean }) {
  const Comp = asChild ? Slot : "span"

  return (
    <Comp
      data-slot="badge"
      // Tanda jenis = variant/tone kit yang dirender: tone bila ada, selain itu variant (bawaan "default"; null = tanpa kelas varian, tanpa tanda). Warna yang ditimpa className pemakai tidak terbaca dari tanda.
      data-tone={tone ?? undefined}
      data-variant={
        tone || variant === null ? undefined : (variant ?? "default")
      }
      className={cn(
        // Bila tone dipakai, varian bawaan kit dimatikan (null) agar kelasnya tidak bercampur.
        badgeVariants({ variant: tone ? null : variant, tone }),
        className
      )}
      {...props}
    />
  )
}

export { Badge, badgeVariants, type BadgeTone }
