<script setup lang="ts">
import { computed, ref } from "vue";
import { useRoute, useRouter, RouterLink } from "vue-router";
import {
  LayoutDashboard,
  Package,
  Tags,
  ShoppingCart,
  ReceiptText,
  Boxes,
  Sparkles,
  Lightbulb,
  ClipboardCheck,
  LoaderCircle,
  LogOut,
  PanelLeftClose,
  PanelLeftOpen,
} from "lucide-vue-next";

import { Button } from "@/components/ui/button";
import { useConfirm } from "@/composables/useConfirm";
import { useNotification } from "@/composables/useNotification";
import { useAuthStore } from "@/stores/auth";

withDefaults(defineProps<{
  collapsed: boolean;
  showCollapseControl?: boolean;
}>(), {
  showCollapseControl: true,
});

const emit = defineEmits<{
  toggle: [];
}>();

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const { confirm } = useConfirm();
const notify = useNotification();
const isLoggingOut = ref(false);

const navigation = [
  {
    label: "Dashboard",
    path: "/app/dashboard",
    icon: LayoutDashboard,
  },
  {
    label: "Products",
    path: "/app/products",
    icon: Package,
  },
  {
    label: "Categories",
    path: "/app/categories",
    icon: Tags,
  },
  {
    label: "Sales",
    path: "/app/sales",
    icon: ShoppingCart,
  },
  {
    label: "Expenses",
    path: "/app/expenses",
    icon: ReceiptText,
  },
  {
    label: "Inventory",
    path: "/app/inventory",
    icon: Boxes,
  },
  {
    label: "AI Assistant",
    path: "/app/ai-assistant",
    icon: Sparkles,
  },
  {
    label: "Recommendations",
    path: "/app/recommendations",
    icon: Lightbulb,
  },
  {
    label: "Approval Requests",
    path: "/app/approval-requests",
    icon: ClipboardCheck,
  },
];

const ownerName = computed(
  () => authStore.user?.name || "Business Owner",
);

const ownerEmail = computed(
  () => authStore.user?.email || "",
);

function isActive(path: string) {
  return route.path === path || route.path.startsWith(`${path}/`);
}

async function handleLogout() {
  if (isLoggingOut.value || authStore.isLoggingOut) return;

  const confirmed = await confirm({
    title: "Log out of SENVARA?",
    description: "You will need to sign in again to access your workspace.",
    confirmLabel: "Log out",
    cancelLabel: "Cancel",
  });

  if (!confirmed || isLoggingOut.value || authStore.isLoggingOut) return;

  isLoggingOut.value = true;
  const loadingId = notify.loading("Signing out…", { dedupeKey: "logout-in-progress" });
  let serverLogoutSucceeded = false;

  try {
    await authStore.logout();
    serverLogoutSucceeded = true;
  } catch {
    authStore.clearAuth();
  }

  try {
    notify.dismiss(loadingId);
    await router.replace({ name: "login" });

    if (serverLogoutSucceeded) {
      notify.success("You have been logged out.", { dedupeKey: "logout-complete" });
    }
    else {
      notify.warning("You have been signed out on this device, but the server could not confirm logout.", {
        dedupeKey: "logout-server-unavailable",
      });
    }
  } finally {
    notify.dismiss(loadingId);
    isLoggingOut.value = false;
  }
}
</script>

<template>
  <aside
    class="flex h-full min-h-0 flex-col overflow-hidden border-r border-border bg-white transition-all duration-300"
    :class="collapsed ? 'w-19' : 'w-65'"
  >
    <!-- Brand -->
    <div
      class="flex h-19 shrink-0 items-center border-b border-border"
      :class="collapsed ? 'justify-center px-3' : showCollapseControl ? 'justify-between px-6' : 'justify-start px-6'"
    >
      <RouterLink
        v-if="!collapsed"
        to="/"
        class="rounded-sm text-[23px] font-extrabold tracking-[-1.2px] text-[#172B67] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#16A6E0] focus-visible:ring-offset-2"
      >
        SENVARA
      </RouterLink>

      <Button
        v-if="showCollapseControl"
        variant="ghost"
        size="icon"
        class="size-9 shrink-0 rounded-md text-muted-foreground transition-colors hover:bg-[#F0F8FF] hover:text-[#2457B8] focus-visible:ring-2 focus-visible:ring-[#16A6E0] focus-visible:ring-offset-2"
        :aria-label="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
        :title="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
        @click="emit('toggle')"
      >
        <PanelLeftOpen v-if="collapsed" class="size-5" />
        <PanelLeftClose v-else class="size-5" />
      </Button>
    </div>

    <!-- Navigation -->
    <nav class="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain px-3 py-6">
      <p
        v-if="!collapsed"
        class="mb-3 px-3 text-[10px] font-bold uppercase tracking-[1.5px] text-muted-foreground"
      >
        Main Menu
      </p>

      <RouterLink
        v-for="item in navigation"
        :key="item.path"
        :to="item.path"
        :title="collapsed ? item.label : undefined"
        :aria-label="collapsed ? item.label : undefined"
        class="group flex h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#16A6E0] focus-visible:ring-offset-2"
        :class="
          isActive(item.path)
            ? 'bg-[#2457B8] text-white shadow-sm shadow-blue-900/15'
            : 'text-slate-600 hover:bg-[#F0F8FF] hover:text-[#2457B8]'
        "
      >
        <component
          :is="item.icon"
          class="size-4.75 shrink-0"
          :stroke-width="2"
        />

        <span v-if="!collapsed" class="truncate">
          {{ item.label }}
        </span>
      </RouterLink>
    </nav>

    <!-- Owner Profile -->
    <div class="shrink-0 border-t border-border p-3">
      <div
        class="flex items-center gap-3 rounded-xl p-2"
        :class="collapsed ? 'justify-center' : ''"
      >
        <div
          class="flex size-9 shrink-0 items-center justify-center rounded-full bg-[#E8F1FF] text-sm font-bold text-[#2457B8]"
        >
          {{ ownerName.charAt(0).toUpperCase() }}
        </div>

        <div v-if="!collapsed" class="min-w-0 flex-1">
          <p class="truncate text-sm font-semibold text-[#172B67]">
            {{ ownerName }}
          </p>

          <p class="truncate text-xs text-muted-foreground">
            {{ ownerEmail }}
          </p>
        </div>
      </div>

      <Button
        variant="ghost"
        class="mt-2 w-full justify-start gap-3 rounded-xl px-3 text-sm font-medium text-slate-600 hover:bg-red-50 hover:text-[#C81035]"
        :class="collapsed ? 'justify-center px-0' : ''"
        :title="collapsed ? 'Sign Out' : undefined"
        :aria-label="collapsed ? (isLoggingOut ? 'Signing out' : 'Sign Out') : undefined"
        :disabled="isLoggingOut || authStore.isLoggingOut"
        :aria-busy="isLoggingOut || authStore.isLoggingOut"
        @click="handleLogout"
      >
        <LoaderCircle v-if="isLoggingOut || authStore.isLoggingOut" class="size-4.75 shrink-0 animate-spin motion-reduce:animate-none" />
        <LogOut v-else class="size-4.75 shrink-0" />
        <span v-if="!collapsed">{{ isLoggingOut || authStore.isLoggingOut ? "Signing out…" : "Sign Out" }}</span>
      </Button>
    </div>
  </aside>
</template>
