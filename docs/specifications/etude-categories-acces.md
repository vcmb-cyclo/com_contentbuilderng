# Étude de faisabilité — catégories Joomla et accès par vue (reprise BFNG)

Statut : **étude, aucune décision prise, aucun code modifié.** Elle prépare l'arbitrage du lot 4 de `docs/PLAN-REPRISE-BFNG-2026-12.md`.
Date : 2026-12-29. Base CBNG : branche `claude/docs-etude-categories-7a4e33` (développement `gil_6.1.24`, publié 6.1.23).
Source BFNG : `/home/xavier/workspaces/vcmb/com_breezingformsng` (6.1.6-RC1 à 6.1.6).

Tout ce qui est affirmé ci-dessous a été lu dans le code. Ce qui n'a pas été vérifié est marqué *à vérifier*.

Vocabulaire : une « vue » CBNG est une ligne de `#__contentbuilderng_forms` (BFNG dit « formulaire »).

---

## 1. Ce que BFNG a fait

### 1.1 Catégories (6.1.6-RC1, RC3, 6.1.6)

| Élément | Où (BFNG, `administrator/components/com_breezingformsng/` sauf mention) |
|---|---|
| Une colonne `catid INT UNSIGNED NOT NULL DEFAULT 0` + index `idx_catid` sur les tables formulaires, scripts, pièces (0 = pas encore classé) | ajout idempotent dans `script.php` (racine, ~l. 4325), **pas** dans le fichier SQL |
| Trois « extensions » de catégories Joomla : `com_breezingformsng`, `.scripts`, `.pieces` | `CategoryFiler::LISTS` (`src/Service/Categories/CategoryFiler.php`) |
| Le composant déclare `CategoryServiceInterface` + `CategoryServiceTrait` et nomme la table à compter par section → comptes par catégorie dans le gestionnaire Joomla | `src/Extension/BreezingFormsNGComponent.php` (`getTableNameForSection`, `getStateColumnForSection`) |
| Migration des « packages » en catégories : une catégorie par package (alias dérivé de l'identifiant du package, titre du package), « Uncategorised » pour les éléments sans package, catégorie propre pour la bibliothèque standard ; rejouable, ne supprime rien | `CategoryFiler::fileByPackage()`, appelé par `script.php::migratePackagesToCategories()` et par l'import de paquet (`PackageTransferModel` ~l. 626, après le commit car l'arbre de catégories verrouille sa table) |
| Reclassement des éléments dont la catégorie a disparu vers « Uncategorised » | `CategoryFiler::refileOrphans()`, appelé à la suppression définitive d'une catégorie dans la corbeille (`DashboardController::emptyCategoriesTrash`) |
| Choix d'une catégorie publiée à la création (si « Uncategorised » est dépubliée) | `Service/Categories/FormCategory::resolve()` |
| Filtre par catégorie dans les listes, avec les sous-catégories (jointure sur `lft`/`rgt`) | `Model/FormsModel.php` l. 81-95 ; `Model/PackageListModel.php` l. 90-103 (scripts, pièces) ; colonne `category_title` par sous-requête |
| Compte par catégorie → lien vers la liste filtrée ; redirection pour garder le menu latéral ouvert | `Controller/DisplayController.php` l. 49-55 |
| Sélection d'une catégorie entière à l'export | `PackageTransferModel::getExportCategories()` (l. 1211) ; l'identifiant de catégorie ne voyage jamais dans le fichier d'export (l. 1669, 2266) |
| Corbeille du tableau de bord : catégories incluses | `Service/TrashInventoryService.php`, `View/Dashboard/HtmlView.php` |
| Entrées de menu « Catégories » + raccourci « nouvelle catégorie » | `script.php` ~l. 2898 |
| ACL : sections `category`, `category.scripts`, `category.pieces` et `form` dans `access.xml` | `access.xml` |

### 1.2 Accès par formulaire (6.1.6-RC2, 6.1.6)

| Élément | Où |
|---|---|
| Trois colonnes sur la table formulaires : `access INT UNSIGNED DEFAULT 0` (niveau d'accès, 0 = non restreint), `bf_mode VARCHAR(12) DEFAULT 'inherit'`, `acl_rules TEXT NULL` (règles JSON par groupe) | `script.php` ~l. 4309-4322 ; `sql/install.mysql.utf8.sql` l. 77 |
| Quatre modes : `inherit`, `direct`, `embed`, `menu`. `inherit` remonte l'arbre des catégories (paramètre `bf_mode` dans les `params` de la catégorie) ; sans valeur trouvée → `direct` | `components/.../Service/Security/FrontendMode.php::resolve()` (`forms/category.xml` pour le champ de la catégorie) |
| Mode « menu » : l'accès est accepté si la requête vient d'un élément de menu du composant, autorisé (`$menu->authorise`), dont le paramètre `ff_com_name` égale le nom du formulaire ; sinon un jeton de session (2 h, lié à l'utilisateur, au formulaire et à la catégorie) émis par une première entrée valide autorise les requêtes suivantes (POST, cadre, téléversement) | `FrontendMode::check()` |
| Publication et niveau d'accès du formulaire **et de chaque catégorie du chemin** (publiée + niveau visible par l'utilisateur) | `Service/Security/FormAccessPolicy::allows()` ; `FormAccess::assertCanOpen()` |
| Permissions par action (téléverser, payer, voir/exporter/supprimer les réponses) : règles Joomla de l'actif de la catégorie (`asset_id`) fusionnées avec `acl_rules` du formulaire ; `core.admin` passe toujours | `FormAccess::granted()` ; `Service/FormAccessSettings.php` (formulaire d'édition `forms/frontend-access.xml`, `layouts/forms/advanced_options.php`) |
| Défaut conservateur à la mise à jour : `breezingformsng.upload` et `.pay` accordés au groupe 1 si aucune règle n'existe, pour ne pas casser les formulaires publics existants | `script.php::setFormAccessDefaults()` |
| Les copies et les exports gardent les règles ; l'import **refuse** si groupes, niveaux ou catégories restreintes ne se résolvent pas sûrement | `Service/FormAccessPackage.php` ; `PackageTransferModel` l. 51, 2117-2126 |
| Versionnage des formulaires inclut `catid`, `access`, `bf_mode`, `acl_rules` | `Service/FormVersioning.php` l. 44 |

### 1.3 Mécanisme de schéma BFNG

`sql/updates/mysql/6.1.6.sql` et `6.1.6-RC2.sql` sont des **marqueurs d'une ligne** (« No schema changes. Schema changes are applied idempotently by script.php »). Les `ALTER` sont dans `script.php`, rejouables (test d'existence de la colonne avant ajout).

---

## 2. Ce que CBNG a déjà

Vérifié dans le code de ce dépôt :

- **Aucune catégorie Joomla pour les vues.** `#__contentbuilderng_forms` n'a ni `catid` ni `access` (`admin/sql/install.sql` l. 264-425). `ContentbuilderngComponent` implémente `BootableExtensionInterface` et `RouterServiceInterface`, pas `CategoryServiceInterface` (`admin/src/Extension/ContentbuilderngComponent.php` l. 37). Le manifeste n'a pas d'entrée de menu « Catégories » (`contentbuilderng.xml` l. 57-63 : vues, stockages, à propos).
- **Collision de vocabulaire.** Dans CBNG, « catégorie » désigne partout la **catégorie des articles générés** : `default_category`, `cb_category_id`, `cb_category_menu_filter`, `ArticleService`, `MenucategoryField`, `CategoriesField`. À ne pas confondre avec une catégorie de vues (voir §6, question 1).
- **Un regroupement existe déjà : `tag`** (texte libre, `FormTable::$tag`, valeur `default` si vide — `FormModel.php` l. 1103). Liste admin : filtre par étiquette mémorisé par utilisateur dans `#__user_profiles` (`FormsModel::populateState`, `admin/tmpl/forms/default.php` l. 321-337). Pas de comptes, pas d'arbre, pas de sélection à l'export, pas de gestion centralisée.
- **Liste admin des vues** : `FormsModel` (champs triables `a.id … a.ordering`, filtres `state`/`search`/`tag`), `View/Forms/HtmlView.php` (barre d'outils), `tmpl/forms/default.php` (544 lignes, tableau + filtres en HTML maison avec `js-cb-filter-change`).
- **Export/import de configuration** : `ConfigExportService` (sélection par identifiants de vues, `applyFilters`), `ConfigImportService` (import par clé naturelle `name`, l. 351). Aucune notion de catégorie. L'import écrit des lignes `#__contentbuilderng_forms` colonne par colonne : toute nouvelle colonne passe par là *(à vérifier : liste blanche ou non)*.
- **ACL** (`admin/access.xml`) : sections `component` (`core.*`, `contentbuilderng.manage`, `contentbuilderng.admin`) et `form` (`core.delete`, `core.edit`, `core.edit.state`, déclarées pour « FormController autorise core.edit contre `com_contentbuilderng.form.<id>` »). Pas de section `category`.
- **Accès frontal à une vue** : `PermissionService::setPermissions()` (l. 230+) charge la vue avec `published = 1` (sauf aperçu administrateur signé), jointe à `#__contentbuilderng_users` et à `config`, puis les permissions par groupe/utilisateur (voir/nouveau/éditer…, `verification_required_*`). Aucun contrôle de niveau d'accès Joomla (`getAuthorisedViewLevels` n'apparaît ni dans `site/src` ni dans `admin/src`) ; aucun contrôle « la requête vient-elle d'un élément de menu ». `Dispatcher` lit les paramètres du menu actif quand il y en a un, mais un lien direct `?option=com_contentbuilderng&view=list&id=15` est traité de la même façon. `default_access` n'est pas un accès à la vue : c'est le niveau d'accès des **articles générés**.
- **Schéma** : fichiers `admin/sql/updates/mysql/<version>.sql` versionnés (`<update><schemas>` dans le manifeste). Beaucoup sont des marqueurs (« No schema changes », ex. `6.1.23-RC6.sql`). Les colonnes ajoutées sont protégées par `SchemaService` (test sur `getTableColumns`, `ALTER … ADD COLUMN` rejouable, l. 250-275).
- Tests : `admin/tests/Unit/` (dossiers `Sql`, `Installer`, `Service`, `Model`, `Security`, `Site`…) ; PHPStan niveau 9.

---

## 3. Écart

| Fonction BFNG | CBNG | Écart |
|---|---|---|
| Catégories Joomla pour les éléments | rien (`tag` libre) | tout : colonne, extension de catégories, interface Joomla, migration |
| Scripts et pièces catégorisés | n'existent pas dans CBNG | **sans objet** : seules les vues sont concernées |
| Migration « packages » → catégories | CBNG n'a pas de packages ; l'équivalent est `tag` | à créer, source = `tag` (décision) |
| Filtre par catégorie (avec sous-catégories) | filtre par `tag` | à ajouter à `FormsModel` + `tmpl/forms/default.php` |
| Comptes par catégorie | non | interface de service du composant (trait Joomla) |
| Sélection par catégorie à l'export | export par identifiants de vues | à ajouter à l'écran d'export de configuration *(écran exact à localiser : `Configtransfer`)* |
| Accès par formulaire : mode direct/menu/hérité | non ; pas de lien entre accès et menu | logique entière à créer |
| Niveau d'accès par formulaire + règles par action | permissions par groupe déjà présentes (voir §2), pas de niveau d'accès | à concilier avec le modèle existant, risque de double système |
| Publication/accès de la catégorie appliqués | n/a | à créer côté site |
| Corbeille du tableau de bord avec catégories | *à vérifier* : existence d'une corbeille CBNG | non étudié |

---

## 4. Changements de schéma

Requis par `MIGRATION.md` : un fichier versionné `admin/sql/updates/mysql/<version>.sql` (la version = celle de livraison, à fixer avec Gilles ; ne pas inventer).

### 4.1 Catégories (partie A)

```sql
ALTER TABLE `#__contentbuilderng_forms`
    ADD COLUMN `catid` int unsigned NOT NULL DEFAULT '0',
    ADD KEY `idx_catid` (`catid`);
```

Plus : mise à jour de `admin/sql/install.sql` (même colonne, commentaire de colonne dans l'en-tête de la table), création des catégories et classement des vues (PHP : le `Joomla\CMS\Table\Category` ne se fait pas en SQL pur).

### 4.2 Accès par vue (partie B)

```sql
ALTER TABLE `#__contentbuilderng_forms`
    ADD COLUMN `access_mode` varchar(12) NOT NULL DEFAULT 'inherit',
    ADD COLUMN `access`      int unsigned NOT NULL DEFAULT '0';
```

`acl_rules` de BFNG n'est **pas** repris dans cette proposition : CBNG a déjà ses permissions par groupe (§2). À trancher (question 6).

### 4.3 Réserve sur le mode d'exécution

Un `ALTER … ADD COLUMN` n'est pas rejouable en MySQL (l'option « si absent » n'est pas dans la syntaxe MySQL : *à confirmer sur la version cible*). BFNG a contourné en laissant le fichier `.sql` vide et en faisant l'ajout dans `script.php`. CBNG a déjà `SchemaService` pour cela. Deux options :

1. fichier `.sql` contenant les `ALTER` (exécutés une fois par Joomla via `#__schemas`) **et** garde-fou dans `SchemaService` pour les sites déjà modifiés à la main ;
2. fichier `.sql` marqueur + ajout rejouable dans `SchemaService` (calque de BFNG).

Recommandation : option 2, comme BFNG et comme les colonnes d'affichage existantes (`SchemaService` l. 250-275) ; le fichier versionné existe quand même (obligatoire) et documente la modification. Un test `admin/tests/Unit/Sql` vérifie la syntaxe MySQL, comme le test `GroupConcatSeparatorSyntaxTest` existant.

---

## 5. Fichiers touchés (estimation d'après la lecture)

**Partie A — catégories**
- `admin/sql/install.sql`, `admin/sql/updates/mysql/<version>.sql` (nouveau), `admin/src/Service/SchemaService.php`
- `admin/src/Extension/ContentbuilderngComponent.php` (+ `CategoryServiceInterface`, trait, `getTableNameForSection`)
- `admin/access.xml` (section `category`)
- `contentbuilderng.xml` (entrée de menu Catégories) et/ou `script.php`/`InstallerService` (BFNG le fait en script)
- `admin/src/Table/FormTable.php` (`$catid`), `admin/src/Model/FormModel.php` (sauvegarde, copie `copyByIds`, valeur par défaut), `admin/forms/form.xml` + `admin/tmpl/form/edit.php` (champ catégorie)
- `admin/src/Model/FormsModel.php`, `admin/src/View/Forms/HtmlView.php`, `admin/tmpl/forms/default.php` (filtre, colonne, tri)
- `admin/src/Controller/DisplayController.php` (redirection des comptes, comme BFNG)
- `admin/src/Service/ConfigExportService.php`, `ConfigImportService.php`, écran `Configtransfer` (sélection par catégorie ; `catid` ne doit pas voyager)
- Nouveau service de classement (équivalent de `CategoryFiler`) + appel dans `script.php`
- `admin/language/{en-GB,fr-FR,de-DE}/com_contentbuilderng.ini` (+ fichiers `.sys` si le menu y est traduit)
- Tests : `admin/tests/Unit/` (classement, migration, filtre, SQL)

**Partie B — accès par vue**
- Schéma et formulaire d'édition comme ci-dessus
- `admin/src/Service/PermissionService.php` (point d'entrée de l'accès frontal ; 759 lignes), `site/src/Dispatcher/Dispatcher.php` (seul endroit qui voit à la fois la requête et l'élément de menu actif), `site/src/Controller/ListController.php`, `DetailsController.php`, `EditController.php`, `ExportController.php`, `ApiController.php` (chaque entrée frontale doit appliquer la règle), `site/src/Model/PublicformsModel.php`
- Nouveau service d'accès (équivalent de `FrontendMode` + `FormAccessPolicy`), paramètre de catégorie `access_mode` (`forms/category.xml` équivalent)
- `ConfigExport/ImportService` (les règles d'accès voyagent, l'import refuse en cas d'ambiguïté, comme BFNG)
- Traductions, tests de sécurité (`admin/tests/Unit/Security`)

---

## 6. Risques

1. **Migration de données (A).** Source `tag` : texte libre, insensible à la casse dans le filtre actuel (`strtolower` dans `tmpl/forms/default.php`). Deux étiquettes « Ventes » / « ventes » donneraient deux catégories ou une, selon la règle d'alias. Valeur `default` imposée si vide : doit devenir « Uncategorised » et pas une catégorie nommée « default ». BFNG a rendu la migration rejouable et sans suppression ; même exigence ici.
2. **Verrou de l'arbre de catégories.** BFNG a dû appeler le classement *après* le commit de l'import car l'arbre verrouille sa table (`PackageTransferModel` l. 626). Même piège pour l'import de configuration CBNG si elle est transactionnelle (*à vérifier*).
3. **Désinstallation et suppression.** Les catégories d'extension `com_contentbuilderng` restent dans `#__categories` après désinstallation si rien ne les retire (`admin/sql/uninstall.sql` et `script.php` à vérifier). Suppression d'une catégorie : prévoir le reclassement (BFNG : `refileOrphans`).
4. **Collision de nom « catégorie »** (§2) : confusion dans l'interface, la documentation et les traductions existantes (`cb_category_id`…). Risque d'erreur de `extension` : les catégories d'articles utilisent `com_content`, pas la nôtre.
5. **ACL — double système (B).** CBNG a déjà des permissions par vue/groupe/utilisateur ; ajouter niveau d'accès + modes + règles BFNG créerait deux couches. Un défaut mal posé ouvre ou ferme des vues publiques existantes. BFNG a posé un défaut conservateur à la mise à jour (`setFormAccessDefaults`) ; il faudrait l'équivalent (`inherit` → comportement actuel = lien direct accepté).
6. **ACL — surface d'application (B).** Aujourd'hui l'accès vue passe par `PermissionService`, mais les contrôleurs frontaux sont nombreux (liste, détails, édition, export, API, formulaires publics). Une entrée oubliée contourne le mode « menu ». Le mode « menu » de BFNG demande en plus un jeton de session pour les requêtes suivantes (POST, cadre) : c'est le plus fragile à reproduire.
7. **Liens existants.** Les URL directes déjà diffusées (e-mails, sites tiers) cesseraient de fonctionner si un administrateur bascule en « menu » ; les exports et le cache de liens (`force_menu_item_id`) interagissent *(à vérifier)*.
8. **Export/import de configuration.** Un `catid` écrit tel quel pointerait vers une autre catégorie sur le site cible : BFNG ne l'exporte pas. Les règles d'accès importées avec des groupes inconnus : BFNG refuse l'import.
9. **Règles du dépôt.** Joomla 6 natif seulement ; pas de repli : le gestionnaire de catégories natif suffit. Traductions en-GB/fr-FR/de-DE ensemble ; contraste avec `docs/specifications/frontend-graphic-charter.md` si l'interface frontale change (peu probable ici). Base validée `6.1.10-RC06` pour les paramètres de menu : si le réglage d'accès apparaît dans les paramètres de menu, vérifier la non-régression (ordre des types de menu, persistance, Reset, traductions).
10. **Pas de test local Joomla** : mémoire du projet, le composant n'est pas déployé en local ; la validation UI sera manuelle (RC privée), conformément à `SECURITY.md`.

---

## 7. Découpage en étapes livrables

Chaque étape est livrable seule.

| # | Étape | Contenu | Dépend de | Estimation grossière* |
|---|---|---|---|---|
| A1 | Schéma + extension de catégories | colonne `catid`, `.sql` versionné, `SchemaService`, `CategoryServiceInterface`, `access.xml`, menu Catégories, classement initial (tout en « Uncategorised », ou depuis `tag`) | décision Q1-Q3 | 2-3 j |
| A2 | Édition + liste | champ catégorie dans l'édition de la vue, copie, colonne + filtre (avec sous-catégories) dans la liste, redirection des comptes | A1 | 2 j |
| A3 | Export/import | sélection par catégorie, `catid` hors du fichier, avertissement à l'import | A2 | 1-2 j |
| A4 | Migration depuis `tag` (si décidée) + corbeille | catégories créées d'après `tag`, reclassement des orphelins | A1 | 1-2 j |
| B1 | Accès : modèle de données et réglages | colonnes, formulaire d'édition, paramètre de catégorie, **sans effet encore** | A1 si « hérité de la catégorie » | 1-2 j |
| B2 | Accès : application côté site | service d'accès, appel dans `Dispatcher`/contrôleurs, tests de sécurité | B1 | 4-6 j (le gros du risque) |
| B3 | Export/import des règles | cohérence, refus d'import ambigu | B2 | 1-2 j |
| — | Traductions, changelog (`AGENTS.md`), RC privée, tests manuels | transversal | — | 1-2 j par partie |

\* Estimation grossière, en jours de développement avec relecture, sans la recette manuelle Joomla. Partie A ≈ 7-10 j, partie B ≈ 7-10 j. Non calibrée : aucune mesure de vitesse du dépôt n'a été faite.

Ordre conseillé si les deux sont retenues : A1 → A2 → A3, puis B. La partie B peut se faire sans A si on abandonne « hérité de la catégorie » (3 modes au lieu de 4).

---

## 8. Questions de décision pour Gilles

1. **Nom.** Comment éviter la confusion avec la catégorie des articles générés (`default_category`, `cb_category_id`) ? Libellé d'interface proposé : « Catégorie de la vue » (clé de langue distincte).
2. **`tag` : on garde, on remplace ou on migre ?** Option 1 : garder `tag` à côté des catégories. Option 2 : migrer chaque étiquette en catégorie puis retirer le filtre par étiquette (change l'écran validé). Option 3 : migrer sans retirer.
3. **Ce que contient « Uncategorised »** après migration si `tag` est ignoré : toutes les vues existantes ? Niveau (racine) ?
4. **Sous-catégories** : arborescence libre comme BFNG (filtre incluant les enfants) ou un seul niveau ?
5. **Accès par vue : vrai besoin ?** Quel cas concret ? Aujourd'hui CBNG accepte un lien direct vers toute vue publiée si les permissions de groupe le permettent. Le mode « menu » (BFNG) doit-il exister, ou seulement un niveau d'accès Joomla par vue ?
6. **`acl_rules` de BFNG** : reprendre ou rester sur les permissions CBNG existantes ? (Reprendre = deux systèmes.)
7. **Défaut pour les vues existantes** à la mise à jour : lien direct accepté (aucun changement de comportement, recommandé) ?
8. **« Hérité de la catégorie »** (mode `inherit` + niveau d'accès/publication de la catégorie qui s'imposent à la vue) : oui ? Cela rend la publication d'une catégorie capable de masquer toutes ses vues côté site.
9. **Périmètre de l'export par catégorie** : seulement l'export de configuration, ou aussi l'export des données/enregistrements ?
10. **Version de livraison** (nom du fichier SQL) et **RC** : à quelle version de développement ?
11. **Découpage** : A seule d'abord (recommandé : valeur claire, risque faible), puis décision sur B ?

---

## 9. Pistes non explorées dans cette étude

Corbeille du tableau de bord CBNG (existe-t-elle ?), paramètres de menu CBNG (`MenuViewDefaultsHelper`) comme lieu du réglage d'accès, écran `Configtransfer` exact, API (`ApiController`, spécification OpenAPI) et accès par vue, désinstallation. Ils ne changent pas la forme du découpage, mais peuvent faire varier les estimations.
