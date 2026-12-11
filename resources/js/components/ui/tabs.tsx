import * as TabsPrimitive from "@radix-ui/react-tabs"
import * as React from "react"

import { cn } from "@/lib/utils"

// Tab bergaris bawah gaya shadcn (D-333): aktif berteks foreground dengan garis bawah tebal, tidak aktif berteks muted,
// tanpa kotak atau latar. Target 44px di ponsel, 40px mulai 768px (`md:h-10`, design/03-layout-navigation-tab.md §Tab bergaris). Berat huruf sama di
// kedua keadaan agar lebar tab tidak berubah saat berpindah. Hanya token dan skala Tailwind.
function Tabs({
  className,
  ...props
}: React.ComponentProps<typeof TabsPrimitive.Root>) {
  return (
    <TabsPrimitive.Root
      data-slot="tabs"
      className={cn("flex flex-col gap-4", className)}
      {...props}
    />
  )
}

function TabsList({
  className,
  ...props
}: React.ComponentProps<typeof TabsPrimitive.List>) {
  return (
    <TabsPrimitive.List
      data-slot="tabs-list"
      className={cn("flex items-end gap-8 border-b border-border", className)}
      {...props}
    />
  )
}

function TabsTrigger({
  className,
  ...props
}: React.ComponentProps<typeof TabsPrimitive.Trigger>) {
  return (
    <TabsPrimitive.Trigger
      data-slot="tabs-trigger"
      className={cn(
        "relative inline-flex h-11 items-center justify-center gap-1.5 rounded-sm px-1 text-base font-medium whitespace-nowrap text-muted-foreground transition-colors md:h-10",
        "hover:text-foreground data-[state=active]:text-foreground",
        "after:absolute after:inset-x-0 after:-bottom-px after:h-0.75 after:bg-transparent data-[state=active]:after:bg-foreground",
        "outline-none focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring",
        "disabled:pointer-events-none disabled:opacity-50",
        className
      )}
      {...props}
    />
  )
}

function TabsContent({
  className,
  ...props
}: React.ComponentProps<typeof TabsPrimitive.Content>) {
  return (
    <TabsPrimitive.Content
      data-slot="tabs-content"
      // Panel selalu diawali kolom cari/kontrol: tidak ikut urutan Tab (tab aktif → isi panel, R6).
      tabIndex={-1}
      className={cn(
        "outline-none focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring",
        className
      )}
      {...props}
    />
  )
}

export { Tabs, TabsList, TabsTrigger, TabsContent }
