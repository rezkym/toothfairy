import { cva, type VariantProps } from "class-variance-authority"
import { CircleAlert, CircleCheck, Info, TriangleAlert } from "lucide-react"
import * as React from "react"

import { cn } from "@/lib/utils"

// Latar, teks, tepi, dan ikon tiap varian = design/04-components/02-cards-alerts-badges.md §3 [D-61].
const alertVariants = cva(
  "relative w-full rounded-lg border px-4 py-3 text-sm grid grid-cols-[calc(var(--spacing)*4)_1fr] gap-x-3 gap-y-0.5 items-start [&>svg]:size-4 [&>svg]:translate-y-0.5 [&>svg]:text-current",
  {
    variants: {
      variant: {
        info: "border-info-border bg-info-soft text-info-foreground",
        success:
          "border-success-border bg-success-soft text-success-foreground",
        warning:
          "border-warning-border bg-warning-soft text-warning-foreground",
        danger: "border-danger-border bg-danger-soft text-danger-foreground",
      },
    },
    defaultVariants: {
      variant: "info",
    },
  }
)

const alertIcons = {
  info: Info,
  success: CircleCheck,
  warning: TriangleAlert,
  danger: CircleAlert,
} as const

function Alert({
  className,
  variant = "info",
  children,
  ...props
}: React.ComponentProps<"div"> & VariantProps<typeof alertVariants>) {
  const resolvedVariant = variant ?? "info"
  const Icon = alertIcons[resolvedVariant]

  return (
    <div
      data-slot="alert"
      data-variant={resolvedVariant}
      // Hanya danger yang diumumkan segera (design/04-components/02-cards-alerts-badges.md §3).
      role={resolvedVariant === "danger" ? "alert" : "status"}
      className={cn(alertVariants({ variant: resolvedVariant }), className)}
      {...props}
    >
      <Icon aria-hidden="true" />
      {children}
    </div>
  )
}

function AlertTitle({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="alert-title"
      className={cn(
        "col-start-2 min-h-4 font-semibold",
        className
      )}
      {...props}
    />
  )
}

function AlertDescription({
  className,
  ...props
}: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="alert-description"
      className={cn(
        "col-start-2 grid justify-items-start gap-1 text-sm text-current [&_p]:leading-relaxed",
        className
      )}
      {...props}
    />
  )
}

export { Alert, AlertTitle, AlertDescription }
