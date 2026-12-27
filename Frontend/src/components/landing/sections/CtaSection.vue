<script setup lang="ts">
import { ref } from "vue";
import { ArrowRight, Sparkles, CheckCircle2 } from "lucide-vue-next";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { RouterLink } from "vue-router";
import { useGsapSection } from "@/composables/useGsapSection";
import gsap from "gsap";

const sectionRef = ref<HTMLElement | null>(null);

useGsapSection(sectionRef, (element) => {
  const panel = element.querySelector(".cta-panel");
  const panelWrap = element.querySelector(".cta-panel-wrap");

  const label = element.querySelector(".cta-label");
  const heading = element.querySelector(".cta-heading");
  const description = element.querySelector(".cta-description");
  const benefits = gsap.utils.toArray<HTMLElement>(".cta-benefit", element);
  const buttons = element.querySelector(".cta-buttons");
  const glow = element.querySelector(".cta-glow");

  gsap.set(panel, {
    opacity: 0,
    y: 100,
    rotateX: 12,
    scale: 0.94,
    transformPerspective: 1400,
    transformOrigin: "center bottom",
  });

  gsap.set([label, heading, description, buttons], {
    opacity: 0,
    y: 30,
  });

  gsap.set(benefits, {
    opacity: 0,
    x: -20,
  });

  gsap.set(glow, {
    opacity: 0,
    scale: 0.6,
  });

  const timeline = gsap.timeline({
    scrollTrigger: {
      trigger: element,
      start: "top 78%",
      toggleActions: 'play none none none',
    },
  });

  timeline
    .to(panel, {
      opacity: 1,
      y: 0,
      rotateX: 0,
      scale: 1,
      duration: 1.3,
      ease: "power4.out",
    })
    .to(
      glow,
      {
        opacity: 1,
        scale: 1,
        duration: 1.4,
        ease: "power2.out",
      },
      "-=1",
    )
    .to(
      label,
      {
        opacity: 1,
        y: 0,
        duration: 0.6,
      },
      "-=0.7",
    )
    .to(
      heading,
      {
        opacity: 1,
        y: 0,
        duration: 0.9,
        ease: "power3.out",
      },
      "-=0.3",
    )
    .to(
      description,
      {
        opacity: 1,
        y: 0,
        duration: 0.7,
      },
      "-=0.5",
    )
    .to(
      benefits,
      {
        opacity: 1,
        x: 0,
        duration: 0.6,
        stagger: 0.12,
      },
      "-=0.3",
    )
    .to(
      buttons,
      {
        opacity: 1,
        y: 0,
        duration: 0.7,
        ease: "back.out(1.5)",
      },
      "-=0.2",
    );

  // Parallax dipindahkan ke wrapper terpisah.
  gsap.to(panelWrap, {
    y: -12,
    rotateY: 1,
    ease: "none",
    scrollTrigger: {
      trigger: element,
      start: "top bottom",
      end: "bottom top",
      scrub: 2,
      invalidateOnRefresh: true,
    },
  });
});
</script>

<template>
  <section
    id="cta"
    ref="sectionRef"
    class="bg-white px-5 py-20 sm:px-6 sm:py-28 lg:px-8"
  >
    <div class="mx-auto max-w-7xl">
      <div class="cta-panel-wrap">
        <div
          class="cta-panel relative isolate overflow-hidden rounded-3xl border border-white/10 bg-brand-navy px-6 py-16 shadow-[0_35px_100px_-35px_rgba(23,43,103,0.45)] sm:px-12 sm:py-20 lg:px-20"
        >
          <div
            class="cta-glow pointer-events-none absolute -right-24 -top-36 size-96 rounded-full bg-brand-cyan/20 blur-3xl"
          />
          <div
            class="pointer-events-none absolute -bottom-40 -left-20 size-96 rounded-full bg-brand-blue/30 blur-3xl"
          />

          <div
            class="relative grid items-center gap-10 lg:grid-cols-[1fr_auto]"
          >
            <div class="max-w-2xl">
              <Badge
                variant="outline"
                class="cta-label gap-2 border-white/20 bg-white/10 px-3 py-1.5 text-[10px] font-bold tracking-[0.15em] text-cyan-100"
              >
                <Sparkles class="size-3.5" />
                START WITH SENVARA
              </Badge>

              <h2
                class="cta-heading mt-7 text-3xl font-extrabold leading-tight tracking-tight text-white sm:text-4xl lg:text-5xl"
              >
                Make Your Business
                <span class="text-brand-cyan">Easier to Manage.</span>
              </h2>

              <p
                class="cta-description mt-5 max-w-xl text-sm leading-7 text-blue-100/75 sm:text-base"
              >
                Bring your business operations, performance information, and AI
                assistance together in one platform.
              </p>

              <div class="mt-8 flex flex-wrap gap-x-6 gap-y-3">
                <span
                  class="cta-benefit flex items-center gap-2 text-[11px] text-blue-100/80"
                >
                  <CheckCircle2 class="size-4 text-brand-cyan" />
                  Organized Operations
                </span>

                <span
                  class="cta-benefit flex items-center gap-2 text-[11px] text-blue-100/80"
                >
                  <CheckCircle2 class="size-4 text-brand-cyan" />
                  Business Insights
                </span>
              </div>
            </div>

            <div
              class="cta-buttons flex flex-col gap-3 sm:flex-row lg:flex-col"
            >
              <Button
                as-child
                size="lg"
                class="h-11 gap-2 rounded-lg bg-white px-6 text-xs font-bold text-brand-navy hover:bg-brand-ice"
              >
                <RouterLink to="/register">
                  Get Started Free
                  <ArrowRight class="size-4" />
                </RouterLink>
              </Button>

              <Button
                as-child
                size="lg"
                variant="outline"
                class="h-11 rounded-lg border-white/30 bg-white/5 px-6 text-xs font-semibold text-white hover:bg-white/10 hover:text-white"
              >
                <a href="#features">Explore Features</a>
              </Button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
