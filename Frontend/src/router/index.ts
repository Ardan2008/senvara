import { createRouter, createWebHistory } from "vue-router";
import { useAuthStore } from "@/stores/auth";

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),

  routes: [
    {
      path: "/",
      name: "home",
      component: () => import("@/pages/public/HomePage.vue"),
    },
    {
      path: "/login",
      name: "login",
      component: () => import("@/pages/auth/LoginPage.vue"),
      meta: {
        guestOnly: true,
      },
    },
    {
      path: "/register",
      name: "register",
      component: () => import("@/pages/auth/RegisterPage.vue"),
      meta: {
        guestOnly: true,
      },
    },
    {
      path: "/platform/login",
      name: "platform.login",
      component: () => import("@/pages/auth/PlatformLoginPage.vue"),
      meta: {
        guestOnly: true,
      },
    },
    {
      path: "/platform",
      component: () => import("@/layouts/PlatformLayout.vue"),
      meta: {
        requiresAuth: true,
        roles: ["platform_owner", "platform_admin"],
      },
      children: [
        {
          path: "",
          redirect: { name: "platform.dashboard" },
        },
        {
          path: "dashboard",
          name: "platform.dashboard",
          component: () => import("@/pages/platform/PlatformDashboardPage.vue"),
        },
        {
          path: "business-accounts",
          name: "platform.business-accounts",
          component: () => import("@/pages/platform/PlatformBusinessAccountsPage.vue"),
        },
        {
          path: "admin-management",
          name: "platform.admin-management",
          component: () => import("@/pages/platform/PlatformAdminManagementPage.vue"),
          meta: {
            roles: ["platform_owner"],
          },
        },
        {
          path: "profile",
          name: "platform.profile",
          component: () => import("@/pages/shared/ProfilePage.vue"),
        },
      ],
    },
    {
      path: "/app",
      component: () => import("@/layouts/AppLayout.vue"),
      meta: {
        requiresAuth: true,
        roles: ["business_owner"],
      },
      children: [
        {
          path: "",
          redirect: { name: "app.dashboard" },
        },
        {
          path: "dashboard",
          name: "app.dashboard",
          component: () => import("@/pages/app/DashboardPage.vue"),
        },
        {
          path: "products",
          name: "app.products",
          component: () => import("@/pages/app/ProductsPage.vue"),
        },
        {
          path: "categories",
          name: "app.categories",
          component: () => import("@/pages/app/CategoriesPage.vue"),
        },
        {
          path: "sales",
          name: "app.sales",
          component: () => import("@/pages/app/SalesPage.vue"),
        },
        {
          path: "expenses",
          name: "app.expenses",
          component: () => import("@/pages/app/ExpensesPage.vue"),
        },
        {
          path: "inventory",
          name: "app.inventory",
          component: () => import("@/pages/app/InventoryPage.vue"),
        },
        {
          path: "ai-assistant",
          name: "app.ai-assistant",
          component: () => import("@/pages/app/AIAssistantPage.vue"),
        },
        {
          path: "recommendations",
          name: "app.recommendations",
          component: () => import("@/pages/app/RecommendationsPage.vue"),
        },
        {
          path: "approval-requests",
          name: "app.approval-requests",
          component: () => import("@/pages/app/ApprovalRequestsPage.vue"),
        },
        {
          path: "profile",
          name: "app.profile",
          component: () => import("@/pages/shared/ProfilePage.vue"),
        },
      ],
    },
    {
      path: "/:pathMatch(.*)*",
      name: "not-found",
      component: () => import("@/pages/NotFoundPage.vue"),
    },
  ],

  scrollBehavior() {
    return { top: 0 };
  },
});

function homeForRole(role?: string): { name: string } {
  if (role === "platform_owner" || role === "platform_admin") {
    return { name: "platform.dashboard" };
  }
  return { name: "app.dashboard" };
}

router.beforeEach(async (to) => {
  const authStore = useAuthStore();

  if (authStore.token && !authStore.isSessionValidated) {
    try {
      await authStore.fetchProfile();
    } catch {
      // Protected routes remain inaccessible until validation succeeds.
    }
  }

  if (to.meta.guestOnly && authStore.isAuthenticated) {
    return homeForRole(authStore.user?.role);
  }

  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    const loginName = String(to.path).startsWith("/platform") ? "platform.login" : "login";
    return {
      name: loginName,
      query: { redirect: to.fullPath },
    };
  }

  const roles = to.meta.roles as string[] | undefined;
  if (roles && authStore.isAuthenticated && !roles.includes(authStore.user?.role ?? "")) {
    return homeForRole(authStore.user?.role);
  }

  return true;
});

export default router;
