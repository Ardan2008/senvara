
<template>
  <main class="relative flex min-h-screen flex-col items-center justify-center overflow-hidden bg-[#F8FAFD] px-6 py-12">

    <!-- Background Decoration -->
    <div class="pointer-events-none absolute inset-0 overflow-hidden">
      <div class="absolute -left-32 -top-32 size-96 rounded-full bg-[#2457B8]/[0.035] blur-3xl" />
      <div class="absolute -bottom-40 -right-32 size-112 rounded-full bg-[#16A6E0]/4.5 blur-3xl" />

      <div
        class="absolute inset-0 opacity-[0.025]"
        style="background-image: radial-gradient(#2457B8 1px, transparent 1px); background-size: 24px 24px;"
      />
    </div>

    <!-- Content -->
    <div class="relative z-10 flex w-full max-w-lg flex-col items-center text-center">

      <!-- Illustration -->
      <div class="relative mb-8 flex size-36 items-center justify-center">
        <div class="absolute inset-0 rounded-full border border-[#2457B8]/10" />
        <div class="absolute inset-3 rounded-full border border-dashed border-[#2457B8]/20" />

        <div class="relative flex size-24 items-center justify-center rounded-[2rem] border border-white bg-white shadow-[0_12px_40px_-12px_rgba(36,87,184,0.22)]">
          <svg
            viewBox="0 0 64 64"
            fill="none"
            class="size-14"
            xmlns="http://www.w3.org/2000/svg"
          >
            <path
              d="M19 13H38L49 24V49C49 51.2 47.2 53 45 53H19C16.8 53 15 51.2 15 49V17C15 14.8 16.8 13 19 13Z"
              fill="#EEF4FF"
              stroke="#2457B8"
              stroke-width="2"
            />
            <path
              d="M38 13V23C38 24.1 38.9 25 40 25H49"
              stroke="#2457B8"
              stroke-width="2"
              stroke-linejoin="round"
            />
            <path
              d="M24 33H40M24 40H35"
              stroke="#8BA9DF"
              stroke-width="2.5"
              stroke-linecap="round"
            />
            <circle cx="43" cy="44" r="10" fill="white" stroke="#16A6E0" stroke-width="2.5" />
            <path
              d="M43 39V45"
              stroke="#16A6E0"
              stroke-width="2.5"
              stroke-linecap="round"
            />
            <circle cx="43" cy="49" r="1.3" fill="#16A6E0" />
          </svg>
        </div>

        <span class="absolute right-1 top-5 size-2.5 rounded-full bg-[#16A6E0]" />
        <span class="absolute bottom-5 left-0 size-2 rounded-full bg-[#2457B8]/40" />
      </div>

      <!-- Error Label -->
      <div class="mb-5 inline-flex items-center gap-2 rounded-full border border-[#DCE8FF] bg-white px-3.5 py-1.5 shadow-sm">
        <span class="size-1.5 rounded-full bg-[#2457B8]" />
        <span class="text-[11px] font-semibold uppercase tracking-[0.16em] text-[#2457B8]">
          Page Not Found
        </span>
      </div>

      <!-- Heading -->
      <h1 class="text-[5.5rem] font-extrabold leading-none tracking-[-0.075em] text-[#172B67] sm:text-[7rem]">
        404<span class="text-[#16A6E0]">.</span>
      </h1>

      <h2 class="mt-5 text-xl font-semibold tracking-tight text-slate-800 sm:text-2xl">
        Oops! You've lost your way.
      </h2>

      <p class="mt-3 max-w-sm text-sm leading-6 text-slate-500">
        The page you're looking for doesn't exist, may have been moved,
        or is temporarily unavailable.
      </p>

      <!-- Action -->
      <div class="mt-8 flex w-full flex-col items-center gap-4">
        <RouterLink
          to="/"
          class="group inline-flex h-11 w-full max-w-55 items-center justify-center gap-2 rounded-xl bg-[#2457B8] px-6 text-sm font-semibold text-white shadow-[0_5px_15px_-5px_rgba(36,87,184,0.45)] transition-all duration-200 hover:-translate-y-0.5 hover:bg-[#172B67] hover:shadow-[0_8px_20px_-5px_rgba(36,87,184,0.35)]"
        >
          <svg
            viewBox="0 0 24 24"
            fill="none"
            class="size-4 transition-transform duration-200 group-hover:-translate-x-1"
            xmlns="http://www.w3.org/2000/svg"
          >
            <path
              d="M19 12H5M12 19L5 12L12 5"
              stroke="currentColor"
              stroke-width="1.8"
              stroke-linecap="round"
              stroke-linejoin="round"
            />
          </svg>
          Return to Home
        </RouterLink>

        <span class="text-xs text-slate-400">
          If you believe this is an error, please contact support.
        </span>
      </div>
    </div>

    <!-- Footer -->
    <div class="absolute bottom-6 z-10 text-center">
      <p class="text-[11px] font-medium tracking-wide text-slate-400">
        SENVARA <span class="mx-1.5 text-slate-300">·</span> Something went wrong?
      </p>
    </div>
  </main>
</template>
