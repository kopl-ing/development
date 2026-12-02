# UX-laag audit — 2026-12-02

Nulmeting voor het design system: wat staat er, wat is systeem, wat is drift. Scope: 189 Blade-views in `k-core/views` en `k-extensions/*/views`, alle CSS-bronbestanden (`k-core/resources/css`, `k-extensions/*/css`, `*/resources/css`), de thema's `kopling` (default), `delft` en `midnight`. Contrastwaarden zijn berekend (WCAG 2.x relatieve luminantie), niet geschat.

## Sterk

- **Kleurdiscipline**: één ruwe paletklasse in alle views (`text-white`, `k-core/views/person/avatar.blade.php`), vijf arbitrary values. Alle extensie-CSS gaat via daisyUI-variabelen met fallback.
- **Theming-architectuur**: `ChangesTheme` + `Ux\Theme\Token` overschrijft sparse op `:root[data-theme="kopling"]`; DB-rows (`theme_tokens`) daarbovenop. Goede basis om een tokensysteem op te bouwen.
- `reactions` respecteert `prefers-reduced-motion`.

## Bevindingen

### 1. Contrast faalt op structurele plekken (AA = 4.5:1)

| Combinatie | kopling | delft | midnight |
|---|---|---|---|
| `base-content` op `base-100` | 16.70 | 9.62 | 15.12 |
| `opacity-60` muted tekst (67× gebruikt) | 4.55 | **3.24** | 6.00 |
| `opacity-70` (18×) | 6.32 | **4.18** | 7.77 |
| `accent-content` op `accent` | **3.48** | **3.58** | 7.21 |
| `primary-content` op `primary` | 8.00 | 8.22 | 4.86 |

Op `base-200` liggen de opacity-waarden nog lager.

- **Avatars** — `Person::colorFor()` = `hsl(crc32 % 360, 45%, 45%)` met witte tekst: **181/360 tinten < 4.5:1** (tinten 24–204, slechtst 2.58 bij geel). HSL-lichtheid is niet perceptueel; OKLCH met vaste L geeft uniform contrast over alle tinten.
- **Tags** — tekst hardcoded `color:#fff` ongeacht de beheerderskleur. Demo-seed faalt al: `#0d9488` 3.74, `#e8590c` 3.58. On-color moet berekend worden.

### 2. Geen semantisch muted-token

`opacity-60/70/80/50` (≈93×) is de facto het secundaire-tekstsysteem. `opacity` dimt het hele element (iconen, links, badges erin), en de waarde verschilt per call site.

### 3. Typografie zonder systeem

- Geen font ingesteld (Tailwind system stack); `Token::FontSans` bestaat maar wordt niet gezet.
- `h1` in 5 varianten over 12 extensies (`text-2xl font-bold`, `+ mb-6`, `text-3xl`, `text-4xl font-extrabold`, `card-title text-xl`); geen page-header-patroon.
- Uppercase sectielabel in 2 varianten (`text-xs font-bold … opacity-60` vs `text-sm font-semibold … opacity-60`).
- In gebruik: 8 tekstgroottes, 5 gewichten.

### 4. Twee concurrerende sectie-recepten

- `card card-border bg-base-100` — core, admin, mcp, oauth.
- `card bg-base-100 border border-base-300 rounded-box` — 9 bestanden (contact, widgets, moderation, composer, pages, tags): `card-border` handmatig nagebouwd.
- `shadow-sm` alleen in composer: elevation is geen bewuste keuze.

### 5. Handgerolde varianten van daisyUI

- `reactions` heeft een eigen modal (`.kop-rmodal*`, ~50 regels CSS) naast `x-k::modal`; mist `<dialog>`-gedrag (focus-trap, Escape, top-layer).
- Tag-badge met inline kleur-style 4× gedupliceerd: `tags/components/tags`, `tags/show`, `tags/admin/index`, `widgets/ux/tags-widget`.

### 6. Thema's dragen nauwelijks identiteit

- `delft` verschilt van de default alleen in `base-content` (lichter slate → contrast 16.7 → 9.6) en radius.
- Spacing, type-schaal, elevation en motion zijn geen tokens: een thema kan alleen kleur, radius, border en font veranderen.

### 7. Custom CSS

Negen `.kop-*`-klassen (reactions, reply-dock, thread-title, mail-client, example). Gerechtvaardigd waar daisyUI niets heeft (`.kop-dock` scrubber, editor); niet bij `.kop-rmodal`.

## Direct opgelost (2026-12-02)

- **Tag-kleur CSS-injectie** — `TagsController` valideerde `color` alleen als `string|max:32`, terwijl de waarde rauw in `style`-attributen belandt (`red;background:url(//x.y/p)` paste). Nu beperkt tot `#rgb`/`#rrggbb`; tests in `tests/Feature/Tags/TagsControllerTest.php`.
- **`aria-label`** op de ✕-knoppen in `poll/views/components/compose-mode.blade.php` (`kopling-poll::messages.remove_option`).
- **Niet-bestaande klasse `hair`** verwijderd uit `composer/views/components/composer.blade.php` en `composer/views/partials/edit.blade.php`.

## Implicaties voor het design system

Het werk zit niet in opruimen maar in een tokenlaag die nu ontbreekt:

1. Semantische tekstniveaus (default / muted / subtle) als tokens, getoetst op AA in elk thema.
2. Type-schaal + één page-header- en sectielabel-patroon.
3. Elevation- en motion-tokens.
4. OKLCH-gegenereerde kleuren met berekende on-colors: avatars, tags, accent.
5. Eén sectie-recept (`card card-border`), tag-badge op één plek.
6. `.kop-rmodal` → `x-k::modal`.

Bevindingen 1 en 2 laten de geplande contrast-gate direct falen — geschikt als eerste test.
