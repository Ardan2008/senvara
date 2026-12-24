<script setup lang="ts">
// Layout
import HomeNavbar from '@/components/landing/layout/HomeNavbar.vue'

// Sections
import HeroSection from '@/components/landing/sections/HeroSection.vue'
import FeaturesSection from '@/components/landing/sections/FeaturesSection.vue'
import HowItWorksSection from '@/components/landing/sections/HowItWorksSection.vue'
import AiAssistantSection from '@/components/landing/sections/AiAssistantSection.vue'
import AboutSection from '@/components/landing/sections/AboutSection.vue'
import CtaSection from '@/components/landing/sections/CtaSection.vue'
import HomeFooter from '@/components/landing/layout/HomeFooter.vue'
</script>

<template>
  <main class="min-h-screen overflow-hidden bg-background">
    <HomeNavbar />
    <HeroSection />
    <FeaturesSection />
    <HowItWorksSection />
    <AiAssistantSection />
    <AboutSection />
    <CtaSection />
    <HomeFooter />
  </main>
</template>
