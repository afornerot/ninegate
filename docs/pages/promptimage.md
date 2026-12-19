# Prompts d'illustration — plaquette Ninegate

Onze visuels à générer, puis à déposer dans `docs/img/` sous les noms indiqués.
Charte Cadoles 2024 : bleu marine `#0F2F3F`, cyan `#6FC7E2`, azur `#329ACA`, orange `#FF974A`,
secondaires `#214DA9`, `#65C148`, `#FFEB3D`, `#FF2F17`, `#FB3199`.
Style : photographie éditoriale nette, lumière froide, surfaces mates, pas de dégradé décoratif,
pas de verre dépoli. **Aucun logo, aucune marque, aucun texte lisible, aucun visage reconnaissable.**

Négatif commun à tous les prompts :
`logo, brand, trademark, apple, microsoft, google, wordmark, text overlay, watermark, signature, letters, fake UI text, glossy plastic, purple gradient, neon haze, distortion, extra fingers, blurry`

---

## 1. `docs/img/hero-workspace.jpg` — bandeau d'accueil

Format : **4:3**, 1280 × 960 minimum (1600 × 1200 recommandé).

```
Overhead editorial photograph of a clean shared workspace desk on a pale icy surface: open notebook, simple pen, small ceramic cup, a few paper sheets arranged with generous negative space. Cold soft daylight from the left. Color accents limited to cyan and a single small orange object. Minimal, technical, institutional mood. No screens with readable content, no logos, no text, no faces. Sharp focus, matte finish, high detail.
```

## 2. `docs/img/pages-meeting.jpg` — composition de pages

Format : **16:9**, 1280 × 720 minimum.

```
Wide editorial photograph of an empty modern communal table in a bright meeting space, minimalist chairs, large windows with soft cold daylight, pale walls, wooden floor, one green plant in a plain pot. Calm institutional atmosphere, cyan-tinted shadows, one small orange accent. Zero branding, zero text, zero people, zero screens. Clean composition, sharp focus, matte finish.
```

## 3. `docs/img/blog-writing.jpg` — blogs

Format : **16:9**, 1280 × 720 minimum.

```
Editorial photograph on a wooden desk: open paper notebook with blank pages, fountain pen, loose manuscript sheets, cup of coffee, soft natural window light. Top-down or three-quarter angle. Fictional scribbles only, illegible. Cyan and orange props on a navy cloth corner. No laptop logos, no brands, no readable text. Sharp, matte, calm.
```

## 4. `docs/img/calendar-schedule.jpg` — calendriers

Format : **16:9**, 1280 × 720 minimum.

```
Editorial photograph of an open paper planner on a pale desk, monthly grid layout, a few colored sticky notes in cyan and orange, pen resting beside it. Blank or abstract grid cells only, no readable words or numbers. Cold daylight, shallow depth of field, institutional and tidy. No logos, no brand marks, no screens.
```

## 5. `docs/img/vault-lock.jpg` — coffre-fort

Format : **16:9**, 1280 × 720 minimum.

```
Close-up editorial still life of a brushed steel padlock and a small ring of brass keys resting on a dark navy surface, subtle cyan rim light, single orange reflection accent. Plain machined metal, no brand engraving, no text. Matte textures, precise focus, quiet and secure atmosphere. No logos, no labels.
```

## 6. `docs/img/team-collab.jpg` — identité & accès

Format : **16:9**, 1280 × 720 minimum.

```
Editorial photograph of two people's hands and forearms only around a plain wooden table with a paper notebook, a glass of water, and a tablet with a turned-off black screen. Faces out of frame. Soft cold daylight, brick wall blurred in background. Collaborative, sober, institutional. No logos, no readable text on clothes or objects, no brands.
```

## 7. `docs/img/tech-code.jpg` — technique / logiciel libre

Format : **21:9** panoramique, 1680 × 720 minimum.

```
Wide abstract photograph of a plain dark monitor screen filled with out-of-focus colored source code, shallow depth of field, navy and cyan tones with sparse orange and green syntax highlights. Blurred enough that no characters are readable. No brand on the monitor bezel, no logos, no UI chrome, no text overlay. Technical, clean, matte.
```

## 8. `docs/img/services-desk.jpg` — mise en route

Format : **16:9**, 1280 × 720 minimum.

```
Editorial photograph of an orderly desk near a window: plain unbranded dark monitor with abstract blurred content, simple keyboard without visible key legends, notebook, green plant in a plain pot, wooden surface. Cold soft light, cyan highlights, one orange object. No logos, no brand marks, no readable text, no people.
```

## 9. `docs/img/annonces-bulletin.jpg` — annonces

Format : **16:9**, 1280 × 720 minimum.

```
Editorial photograph of a plain cork notice board on a pale wall, a few blank paper sheets pinned with simple wooden pins and small colored tabs in cyan and orange, soft cold daylight from the side. No readable words, no logos, no printed brands, no people. Tidy institutional atmosphere, shallow depth of field, matte finish, sharp focus on the sheets.
```

## 10. `docs/img/items-directory.jpg` — items & liens

Format : **16:9**, 1280 × 720 minimum.

```
Editorial photograph of a clean desk surface with a grid of small blank rounded tiles or index cards arranged in rows, each with a simple abstract colored shape icon in cyan, azure and one orange tile, no letters or numbers. Cold soft light, navy mat underneath, institutional and orderly. No logos, no brand marks, no readable text, no screens.
```

## 11. `docs/img/chartes-signature.jpg` — chartes à signer

Format : **16:9**, 1280 × 720 minimum.

```
Editorial photograph of a blank printed document page on a pale wooden desk, a simple fountain pen resting across it, a small orange tab at the corner, soft cold daylight, shallow depth of field. Paper shows only abstract blurred lines, no readable words, no signatures, no logos, no brands, no people. Sober, official, matte finish.
```

---

## Intégration

Les images sont attendues aux emplacements existants dans `docs/index.html` :

| Fichier | Emplacement | Cadre |
|---|---|---|
| `hero-workspace.jpg` | bandeau d'accueil | bannière (fond) |
| `pages-meeting.jpg` | section Pages | 16:9 |
| `blog-writing.jpg` | carte Blogs | 16:9 |
| `calendar-schedule.jpg` | carte Calendriers | 16:9 |
| `vault-lock.jpg` | carte Coffre-fort | 16:9 |
| `annonces-bulletin.jpg` | carte Annonces | 16:9 |
| `items-directory.jpg` | carte Items & liens | 16:9 |
| `chartes-signature.jpg` | carte Chartes à signer | 16:9 |
| `team-collab.jpg` | section Identité | 16:9 |
| `tech-code.jpg` | section Technique | 16:9 |
| `services-desk.jpg` | section Mise en route | 16:9 |

Les cadres recadrent en `object-fit: cover` : cadrer le sujet au centre.
