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
      path: "/app",
      component: () => import("@/layouts/AppLayout.vue"),
      meta: {
        requiresAuth: true,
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
    return { name: "app.dashboard" };
  }

  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    return {
      name: "login",
      query: { redirect: to.fullPath },
    };
  }

  return true;
});

export default router;
