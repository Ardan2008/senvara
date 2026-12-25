import type { Component } from "vue"
import { Activity, Building2, LayoutDashboard } from "lucide-vue-next"

export type PlatformPresentationRole = "platform_owner" | "platform_admin"

export interface PlatformNavigationItem {
  label: string
  to?: string
  icon: Component
}

export interface PlatformPresentationConfig {
  roleLabel: string
  sectionLabel: string
  headerTitle: string
  headerDescription: string
  previewBadge: string
  navigationNote: string
  navigation: PlatformNavigationItem[]
}

const ownerNavigation: PlatformNavigationItem[] = [
  { label: "Dashboard", to: "/platform/dashboard", icon: LayoutDashboard },
  { label: "Business Accounts", to: "/platform/business-accounts", icon: Building2 },
]

/** Platform Monitoring is unregistered; its aggregate content is represented by the shared dashboard component. */
const adminNavigation: PlatformNavigationItem[] = [
  { label: "Dashboard", to: "/platform/dashboard", icon: LayoutDashboard },
  { label: "Platform Monitoring", icon: Activity },
  { label: "Business Accounts", to: "/platform/business-accounts", icon: Building2 },
]

export const PLATFORM_PRESENTATION: Record<PlatformPresentationRole, PlatformPresentationConfig> = {
  platform_owner: {
    roleLabel: "Platform Owner",
    sectionLabel: "Platform Owner",
    headerTitle: "Platform workspace",
    headerDescription: "Platform overview",
    previewBadge: "Platform preview",
    navigationNote: "Platform Owner presentation only. Live data and access are not connected.",
    navigation: ownerNavigation,
  },
  platform_admin: {
    roleLabel: "Platform Admin",
    sectionLabel: "Platform Admin",
    headerTitle: "Platform monitoring workspace",
    headerDescription: "Read-only aggregate overview",
    previewBadge: "Platform preview",
    navigationNote: "Platform Admin presentation only. Read-only monitoring; live data and access are not connected.",
    navigation: adminNavigation,
  },
}
