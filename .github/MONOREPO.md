# Architecture Monorepo (`2.x+`) & Subtree Split

À partir de la branche `2.x`, les **9 composants centraux (`core-components`)** sont intégrés directement dans `src/` tout en restant installables individuellement via Packagist en tant que miroirs en lecture seule :

| Package Composer | Dossier dans `framework` | Dépôt miroir GitHub |
| :--- | :--- | :--- |
| `blitz-php/annotations` | `src/Annotations` | `blitz-php/annotations` |
| `blitz-php/autoloader` | `src/Autoloader` | `blitz-php/autoloader` |
| `blitz-php/cache` | `src/Cache` | `blitz-php/cache` |
| `blitz-php/contracts` | `src/Contracts` | `blitz-php/contracts` |
| `blitz-php/filesystem` | `src/Filesystem` | `blitz-php/filesystem` |
| `blitz-php/session` | `src/Session` | `blitz-php/session` |
| `blitz-php/traits` | `src/Traits` | `blitz-php/traits` |
| `blitz-php/translator` | `src/Translator` | `blitz-php/translator` |
| `blitz-php/utilities` | `src/Utilities` | `blitz-php/utilities` |

## Fonctionnement Composer

- Le fichier racine `composer.json` déclare `"replace": { "blitz-php/<pkg>": "self.version" }` pour chacun des 9 composants et embarque leurs dépendances tierces directement.
- Chaque dossier `src/<Composant>/composer.json` conserve ses métadonnées autonomes (avec des contraintes `^2.0` entre composants) pour les installations hors framework via son dépôt miroir.

## Activation du Subtree Split automatique sur GitHub

Le workflow [`.github/workflows/split.yml`](workflows/split.yml) publie automatiquement les commits (`2.x`, `3.x`) et tags (`2.*`, `3.*`) vers les 9 dépôts miroirs dès que le secret d'organisation est configuré :

1. **Créer le secret d'organisation `MONOREPO_SPLIT_TOKEN`** :
   - Générer un *Fine-grained Personal Access Token* (ou token GitHub App) disposant de la permission **`Contents: Read and write`** sur les 9 dépôts miroirs ci-dessus.
   - L'ajouter dans `https://github.com/organizations/blitz-php/settings/secrets/actions` sous le nom **`MONOREPO_SPLIT_TOKEN`**.
2. **Autoriser le push sur les branches `*.x` des dépôts miroirs** :
   - Dans les rulesets `Protect version branches (*.x)` des dépôts miroirs, ajouter l'acteur/GitHub App correspondant à `bypass_actors` (ou utiliser un dépôt miroir dont `2.x` est dédiée au split automatique).
3. **Tester le split** :
   - Lancer manuellement le workflow **`Monorepo Subtree Split`** (`workflow_dispatch`) depuis la branche `2.x` de `blitz-php/framework`.
