# Plan de reprise BFNG → CBNG (changements des 3 derniers mois)

Source : dépôt `com_breezingformsng`, 1 234 commits du 2026-09-29 au 2026-12-29
(versions 6.1.1 → 6.1.6, `CHANGELOG.md`, `docs/security/`, `docs/audit-2026/`).
Cible : branche `gil_6.1.16` de CBNG, mise à jour sur `origin/main` (6.1.23) le 2026-12-29.

Statut : plan corrigé après mise à jour de la branche. Les constats « CBNG » ci-dessous
ont été relevés sur `origin/main` le 2026-12-29 ; tout ce qui est marqué *à vérifier*
doit être confirmé par lecture du code avant de commencer le lot.

## État comparé

| Domaine | BFNG (6.1.6) | CBNG (constat) |
|---|---|---|
| PHPStan | niveau 9, liste héritée réduite à 0 | **niveau 9 déjà atteint**, baseline de 55 lignes |
| Analyse de contamination | Psalm (taint) en CI | absent |
| CI | build, CodeQL, Psalm, Semgrep, Trivy | build, CodeQL |
| `#[\Override]` | sur toutes les méthodes héritées | 38 fichiers ; manques à mesurer |
| Tests | PHPUnit + tests de caractérisation + e2e Playwright | PHPUnit + smoke Docker |
| Sécurité | audit 2026 (41 constats), 3 CVE corrigées | 4 CVE corrigées en 6.1.23 (exports, aperçu, API) ; pas d'audit complet ; `eval(` dans 8 fichiers |
| Catégories Joomla | oui (6.1.6) | non (*à vérifier*) |
| MCP | oui | absent |

## Lot 1 — Qualité statique

1. Niveau 9 de PHPStan : **déjà fait** sur `main`.
2. `#[\Override]` : 90 ajouts dans 73 fichiers (détection par Psalm, 2026-12-29) ;
   PHPUnit vert (1 070 tests). À indexer et valider.
3. Baseline de 9 entrées (55 lignes) : laissée en l'état. Les cinq `instanceof` toujours vrais
   dépendent de la version des classes Joomla analysées, et les trois paramètres inutilisés
   de `Router` sont imposés par la fabrique du routeur. À réexaminer avec le lot 3.
4. Classes Joomla simulées des tests : `AdminModel` complété (`admin/tests/bootstrap.php`).

## Lot 2 — Sécurité (priorité haute)

Déjà couvert par 6.1.23 : droits d'export, aperçu signé, drapeaux d'aperçu, filtres de l'API.
Chaque point : vérifier d'abord si CBNG est concerné, puis corriger avec un test négatif.

1. **Droits d'accès directs** (6.1.1) : écrans d'édition, scripts/pièces et exports
   vérifient les droits même ouverts par URL directe ; copie = `core.create`.
2. **Code exécutable** (CVE-2026-156694, 6.1.5) : exiger un droit « gérer le code »
   pour modifier tout ce qui finit en PHP (valeurs par défaut, listes de choix,
   traductions, changement de type d'élément). Les 8 fichiers CBNG avec `eval(`
   sont le point de départ ; le modèle de confiance `eval()` documenté dans
   `MIGRATION.md` ne doit pas être modifié sans accord de Gilles.
3. **Fichiers téléversés** (CVE-2026-156695/156696) : dossier protégé contre l'accès
   invité, extensions exécutables refusées sur tous les champs, pièces jointes
   limitées à des documents sûrs, intégrité des fragments.
4. **Sorties** : échapper les attributs rendus, afficher le HTML saisi comme texte
   dans les e-mails, neutraliser les formules dans les exports CSV (F-04/F-39).
5. **SQL et redirections** : listes, sélections et redirections construites à partir
   de valeurs soumises échappées ou limitées au site (`940226e58`, `2b73670f3`).
   Respecter la règle MySQL/MariaDB de `AGENTS.md`.
6. **Export/import de paquets** : exclure les secrets des exports, conserver les
   identifiants existants à l'import, refuser les paquets mal formés avant toute
   création (6.1.5/6.1.6).
7. **Écrans d'administration sensibles** : exiger la permission de configuration
   (statistiques, corbeille, journal d'installation, extensions, audit).
8. **Erreurs publiques** : masquer les détails de base de données au visiteur (F-38).
9. **Limitation anti-abus** : limite horaire des envois invités par adresse IP
   (BFNG 6.1.6) si CBNG expose des formulaires publics.

Livrable du lot : un audit court `docs/security/` (inventaire, constats, backlog)
sur le modèle de BFNG, avant correction.

## Lot 3 — CI et outillage

1. Ajouter les workflows `psalm.yml` (taint), `semgrep.yml`, `trivy.yml` depuis BFNG.
2. Ajouter un seuil de couverture (`coverage-baseline.txt` + `scripts/check-coverage.php`
   existe déjà côté CBNG : l'aligner).
3. Ajouter les tests de caractérisation avant tout refactor (BFNG : `627244b3f`).
4. Ajouter un lecteur XML commun avec tests (`95fa1d0c2`) si CBNG lit des XML de
   façon dispersée (*à vérifier*).
5. Playwright e2e : reprendre `playwright.e2e.config.mjs` quand un Joomla local
   de test sera déployé (aujourd'hui `localhost:9080` n'est pas disponible).

## Lot 4 — Fonctions à porter (selon décision produit)

À arbitrer avec Gilles, aucune n'est présumée utile pour CBNG :

| Fonction BFNG | Intérêt pour CBNG |
|---|---|
| Catégories Joomla (formulaires, scripts, pièces) + migration des « packages » | organisation des vues ; demande un script de migration SQL versionné |
| Enregistrer et fermer sur tous les éditeurs | alignement de l'interface ; respecter la charte frontend |
| Récapitulatif d'installation conservé après redirection | utile pour `script.php` |
| Outils d'audit (bibliothèques, extensions, base de données) | CBNG a déjà `About audit` : comparer avant de dupliquer |
| Accès par formulaire : liens directs / menu autorisé / hérité | à évaluer avec l'ACL actuelle |
| MCP (édition de formulaires par assistant) | hors périmètre actuel |
| Uploader intégré remplaçant Plupload | sans objet : CBNG n'embarque ni Plupload ni autre composant tiers (`etude-plupload-televersement.md`) |

## Lot 5 — Publication

1. Entrées de changelog rédigées selon `AGENTS.md` (public, sans détails internes) ;
   les correctifs de sécurité y sont nommés sans exposer d'exploit avant publication.
2. Traductions en-GB / fr-FR / de-DE mises à jour ensemble pour toute chaîne nouvelle.
3. Paquet RC construit avec `scripts/build-package.sh`, validé avec
   `scripts/validate-package.sh`, puis tests manuels dans Joomla (non automatisables).

## Ordre proposé

1. Lot 1 (étapes 1 et 2) : sans risque fonctionnel, prépare le terrain.
2. Lot 2 : audit d'abord, puis corrections par frontière (accès → code → fichiers → sorties).
3. Lot 3 en parallèle du lot 2.
4. Lot 4 : après décision produit.
5. Lot 5 à chaque version candidate.

## Points ouverts

- Version cible de chaque lot (`gil_6.1.16` ou suivante) : à fixer avec Gilles.
- Les modifications locales en cours (`DashboardController.php`, test `AboutImportSelectionTest.php`)
  restent à part et ne sont pas touchées par ce plan.

## Exécution en parallèle (2026-12-29)

- Lot 2 (audit, documentation seule) : session `audit-securite`.
- Lot 3 (workflows CI) : session `ci-analyse`.
- Lot 1 : session principale. Les lots 2 et 3 ne touchent ni `admin/src`, ni `site/src`, ni `plugins`.
- Lot 4 : attend les décisions produit. Les corrections du lot 2 viendront après l'audit.
