<template>
  <main class="min-h-screen flex flex-col items-center justify-center gap-4">
    <h1 class="text-6xl font-bold">404</h1>

    <p class="text-muted-foreground">
      The page you are looking for could not be found.
    </p>

    <RouterLink
      to="/"
      class="text-primary underline underline-offset-4"
    >
      Return to Home
    </RouterLink>
  </main>
</template>
