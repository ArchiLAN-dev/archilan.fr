# Story 34.11 - Images de l'accueil nettes sur grand écran

**Status:** review
**Epic:** 34 - SEO et performance
**Date:** 2026-12-09
**Issue:** #1273
**Livraison:** hotfix v1.3.2

## Story

En tant que visiteur sur un grand écran,
je veux que l'image de l'événement mis en avant sur l'accueil soit nette,
afin qu'elle soit aussi belle que sur la page de l'événement.

## Constat

Sur un écran de 2560 px, l'image de la section LAN est affichée sur 1171 px, mais `sizes="(min-width: 1024px) 600px,
100vw"` fait charger au navigateur la variante de 640 px : elle est étirée et pixelisée. Les jaquettes du concept ont le
même défaut (`200px` déclaré, environ 370 px affichés).

## Critères d'acceptation

1. L'image de la section LAN déclare la moitié de l'écran au-delà de 1024 px (`50vw`).
2. Les jaquettes du concept déclarent `16vw` au-delà de 1024 px.
3. Test de rendu sur les deux attributs ; `pnpm gates` vert.

## Tasks / Subtasks

- [x] **Task 1** - Corriger les deux `sizes` de `home-sections.tsx`.
- [x] **Task 2** - Test dans `home.test.tsx`, gates, hotfix v1.3.2.
