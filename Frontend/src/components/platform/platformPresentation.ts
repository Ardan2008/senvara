import type { Component } from "vue"
import {
  Building2,
  LayoutDashboard,
  ShieldCheck,
} from "lucide-vue-next"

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
  { label: "Admin Management", to: "/platform/admin-management", icon: ShieldCheck },
]

const adminNavigation: PlatformNavigationItem[] = [
  { label: "Dashboard", to: "/platform/dashboard", icon: LayoutDashboard },
  { label: "Business Accounts", to: "/platform/business-accounts", icon: Building2 },
]

export const PLATFORM_PRESENTATION: Record<
  PlatformPresentationRole,
  PlatformPresentationConfig
> = {
  platform_owner: {
    roleLabel: "Platform Owner",
    sectionLabel: "Platform workspace",
    headerTitle: "Platform administration and business account oversight",
    headerDescription: "Manage SENVARA platform access and monitor business accounts.",
    previewBadge: "Platform Owner",
    navigationNote: "Connected to live SENVARA platform data.",
    navigation: ownerNavigation,
  },
  platform_admin: {
    roleLabel: "Platform Admin",
    sectionLabel: "Platform monitoring workspace",
    headerTitle: "Read-only aggregate overview",
    headerDescription: "Monitor Business Owner account status with read-only access.",
    previewBadge: "Read-only",
    navigationNote: "Read-only platform monitoring workspace.",
    navigation: adminNavigation,
  },
}
