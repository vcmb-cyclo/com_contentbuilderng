# Audit sécurité CBNG — reprise des correctifs BFNG (lot 2)

Date : 2026-12-29 · Référence : branche `claude/docs-audit-securite-7cd3b9` (= `main` au commit `363858efc`, version publiée 6.1.23, développement 6.1.24).
Sources BFNG : `CHANGELOG.md` 6.1.1 à 6.1.6, `docs/security/03-findings.md`, `04-prioritized-backlog.md` (dépôt `com_breezingformsng`).

**Nature du document.** Lecture statique du code, sans modification du code, sans exécution : aucun Joomla local n'est déployé, aucun test HTTP, navigateur ou PHPUnit n'a été lancé. Les niveaux de preuve ci-dessous disent donc ce qui a été lu, pas ce qui a été reproduit. Chaque constat à corriger devra recevoir un test négatif avant correction.

## 1. Périmètre et exclusions

- Déjà corrigé par 6.1.23 et **non refait** ici : CVE-2026-158930 (droits d'export XLSX), -158931 (aperçu signé du stockage), -158963 (drapeaux d'aperçu), -158964 (filtres de l'API), droits de vue des listes/détails/formulaires par les pages d'aide, nouveaux assistants de stockage limités aux administrateurs.
- Modèle de confiance `eval()` (voir `MIGRATION.md`, encadré Phase 3) : **non modifié, non remis en cause**. Le constat C-02 ne propose pas de retirer `eval()` ; il demande une décision de Gilles sur *qui* peut écrire le code que le modèle exécute.
- Hors lot 2 mais rencontré : plugin PayPal de vérification (annexe A).

### Niveaux de preuve

| Niveau | Sens |
|---|---|
| **Confirmé (code)** | Le code a été lu, le comportement se déduit sans ambiguïté ; non exécuté. |
| **Plausible** | Le chemin statique a été lu jusqu'au bout mais dépend d'une configuration ou d'un comportement Joomla à reproduire. |
| **Non concerné** | Contrôle vérifié dans le code : le défaut BFNG n'existe pas ici. |
| **Non vérifié** | Hors de ce qui a été lu (voir §6). |

## 2. Inventaire des surfaces

**Entrée administration.** Joomla impose `core.manage` au composant ; 12 contrôleurs ajoutent `ComponentAccessTrait` (`admin/src/Controller/Traits/ComponentAccessTrait.php:37-58`, `core.manage`) et `TitlesetController` a son propre contrôle (`TitlesetController.php:295-300`). Les tâches d'écriture appellent presque toutes `checkToken()` (voir C-03 pour l'exception). Aucun contrôleur d'administration n'exige un droit plus fin que `core.manage`, sauf `StorageController` (`core.edit` l.82, 655 ; `core.edit.state` l.1262), `FormController` pour les réparations (`core.manage` ou `core.edit` sur l'actif de la vue, l.502-675) et `parent::save()` de Joomla (`core.create`/`core.edit`).

**Entrée site.** `ListController`, `DetailsController`, `EditController`, `ExportController`, `ApiController`, `VerifyController` ; permissions via `PermissionService` (corrigé en 6.1.23). Suppression, état, publication, langue : `checkToken` (`EditController.php:322,401,449,512`, `ListController` idem) ; enregistrement : jeton dans `EditModel.php:818` ; API : `ApiController.php:975-988`.

**Code exécuté (`eval(`, 8 fichiers hors tests).**

| Site | Fichier:ligne | Source du code |
|---|---|---|
| Modèles PHP (`<?php` en tête) | `admin/src/Helper/PhpTemplateHelper.php:48,71` ; `admin/src/Service/TemplateRenderService.php:785,806` | modèles de détails/édition/e-mail/liste stockés en base |
| Code de préparation | `TemplateRenderService.php:1053` (`details_prepare`), `:1401` (`editable_prepare`) | colonnes de `#__contentbuilderng_forms` |
| Valeur par défaut d'élément | `TemplateRenderService.php:1473` via `execPhp` | `#__contentbuilderng_elements.default_value` |
| Validation / action personnalisées | `site/src/Model/EditModel.php:794,810` (appelées l.1377, 1472, 2101) | options d'élément (`custom_validation_script`, `custom_action_script`) |

Les champs concernés sont filtrés en `raw` (`admin/forms/form.xml:106-483`).

**Fichiers.** Téléversement site : `EditModel.php:1202-1370`. Import CSV/XLSX admin : `StorageModel.php:1331,1533`. Import de jeux de titres : `TitlesetController.php:135-187`. Import de configuration : `AboutController.php:939-1007`. Téléchargement : plugin `contentbuilderng_download`. Captcha : `media/images/securimage*`.

**Exports.** XLSX site (`site/tmpl/export/default.php`), export de configuration JSON (`AboutController.php:833-912`), jeux de titres. Aucun export CSV n'a été trouvé.

**Écrans sensibles (admin).** À propos (audit, réparations, journal, export/import de configuration), Configtransfer, Titlesets, Datatable, Storagewizard, Users.

## 3. Constats

Légende de priorité : **P0** corriger avant la prochaine version stable ; **P1** corriger au lot suivant ; **P2** durcissement.

### Droits d'accès directs (point 1)

**C-01 — Suppression, copie et création sans droits dédiés — P1 — Confirmé (code)**
Les actions de gestion ne vérifient que `core.manage` (donné par le dispatcher), pas `core.delete` ni `core.create`, alors que `admin/access.xml` les déclare :
- `FormsController::delete` (l.144) et `copy` (l.181) : jeton seulement ;
- `StoragesController::copy` (l.103) ;
- `StorageController::delete` (l.868) : supprime la table de données (`StorageModel.php:1258`, `DROP TABLE`) ; `listDelete` (l.1036) supprime des enregistrements sans `authorise` ;
- `FormController::add()` (l.137) redirige vers l'écran de création sans `allowAdd`.
Équivalent BFNG : 6.1.1 (« copie = `core.create` », F-25). `parent::save()` reste protégé par `core.create`/`core.edit`.

**C-02a — Actions ACL déclarées mais jamais appliquées — P1 — Confirmé (code)**
`contentbuilderng.manage` et `contentbuilderng.admin` sont définies (`admin/access.xml:54-63`) mais aucune ligne PHP ne les teste (recherche sur `admin/`, `site/`, `plugins/`, `script.php`). L'administrateur croit pouvoir restreindre des groupes avec elles ; elles n'ont aucun effet.

**C-03 — `storage.publish` / `storage.unpublish` sans jeton CSRF — P1 — Confirmé (code)**
`StorageController::publish()`/`unpublish()` (l.1085-1093) → `storagesPublish()` (l.1107-1170) n'appelle jamais `checkToken()`, et déclenche `StorageModel::syncEditedFieldsFromRequest()` (l.1128), qui écrit. Les autres tâches du contrôleur ont le jeton (`publishItem` via `setStorageItemPublished`, l.1243). Une requête forgée contre un administrateur connecté change l'état de champs de stockage.

### Code exécutable (point 2)

**C-02 — Tout ce qui est évalué par `eval()` s'écrit avec `core.manage` seul — P0 (décision de Gilles requise) — Confirmé (code)**
Dans BFNG, CVE-2026-156694 (6.1.5) a introduit un droit « gérer le code ». CBNG n'a pas d'équivalent : quiconque a `core.manage` (typiquement le groupe Gestionnaire, selon la configuration Joomla) peut écrire du PHP exécuté ensuite sur le site, par :
1. l'éditeur de vue : modèles, `*_prepare`, scripts (`form.xml` en `filter="raw"`) ;
2. les options d'élément : valeur par défaut `<?php …`, validation et action personnalisées (`ElementoptionsController::save`, l.91) ;
3. l'import de configuration (`ConfigImportService::importRowsByNaturalKey` écrit toutes les colonnes de `forms` et `elements`) ;
4. la copie de vue (C-01).
Le modèle `eval()` lui-même reste intact. La décision à prendre : réutiliser `core.admin` ou activer enfin `contentbuilderng.admin` (C-02a) comme garde d'écriture de ces colonnes, en conservant le code déjà stocké (comme BFNG « preserving authorized stored dynamic defaults »). Impact observable : un gestionnaire sans ce droit ne peut plus modifier ces champs.
Note de mise à niveau, comme BFNG 6.1.5 : relire le code déjà stocké après la mise à jour, car rien ne le nettoie.

**C-05 — Nom de « type » de vue utilisé dans un chemin de fichier inclus — P1 — Confirmé (code)**
Le champ `type` d'une vue est du texte libre (`admin/forms/form.xml:64`, 255 caractères) ; il est assemblé en chemin puis `require_once` dans `FormSupportService.php:589-635` (`…/types/<type>.php`, `media/contentbuilderng/types/<type>.php`), `PermissionService.php:278-285` et `FormResolverService.php:52`. Aucun filtre `[A-Za-z0-9_]` ni `realpath` n'est appliqué, alors que `FormSourceFactory.php:110-132` utilise, lui, une liste fermée. Avec `../`, un fichier `.php` existant hors du dossier prévu peut être inclus. Le champ est écrit par l'éditeur de vue ou l'import de configuration (donc couvert aussi par C-02). Correction : appliquer la liste fermée de `FormSourceFactory` ou un motif strict.

### Fichiers téléversés (point 3)

**Non concerné (vérifié)** : extensions par défaut refusées (liste blanche `EditModel.php:86-94`, `svg` exclu), liste noire exécutable sur chaque segment du nom (`hasExecutableExtension`, l.103-114 — équivalent de CVE-2026-156696 côté formulaires), `File::makeSafe`, nom ré-assaini et tronqué (l.1297-1318), destination confinée par `is_internal_path` (`ContentbuilderngHelper.php:133-165`), jetons de chemin assainis (`PathHelpersTrait.php:71-106`), valeur d'un champ fichier jamais reprise du POST (l.1176). Pas de téléversement fragmenté dans CBNG (équivalent de l'intégrité des fragments : non concerné). Les CSV/XLSX de l'import admin sont limités à trois extensions.

**C-06 — Protection du dossier de téléversement fragile — P1 — Confirmé (code)**
- Le garde-fou est un `.htaccess` `deny from all` (`FormModel.php:1168,1182` ; `ElementoptionsModel.php:535`) : syntaxe Apache 2.2/`mod_access_compat`, inopérant sous Nginx/IIS.
- Décocher « protéger » **supprime** tout `.htaccess` du dossier (`FormModel.php:1187-1189`, `ElementoptionsModel.php:536-540`), y compris celui posé par la réparation (`UploadDirectoryProtectionAuditHelper.php:33-42`, `php_flag engine off`). BFNG a corrigé exactement cela (F-17).
- Valeur par défaut contradictoire : `default="0"` dans `form.xml:300`, `DEFAULT '1'` dans `install.sql:343` ; une vue créée par l'éditeur démarre donc sans protection.
- Seul un `index.html` est créé hors protection (`EditModel.php`, avant l'écriture).
Équivalent BFNG : CVE-2026-156695 (dossier protégé contre l'accès invité).

**C-07 — Plugin de téléchargement : confinement trop large et pas de contrôle en liste — P1 — Confirmé (code)**
`ContentbuilderngDownload.php:445` n'exige que `is_internal_path` (toute la racine du site, pas le dossier de téléversement) : si une balise `{CBDownload field:…}` pointe un champ texte dont la valeur est `{CBSite}/configuration.php`, le fichier est servi. Le contrôle `authorizeFe('view')` n'est pas exécuté en contexte liste (`if (!$is_list)`, l.329) ; le jeton `sha1($champ.$chemin)` est déterministe, non secret. L'exposition suppose une balise écrite par un administrateur ou un champ texte inscriptible, d'où P1.

**C-08 — Pièces jointes d'e-mail : seulement `file_exists` — P1 — Confirmé (code)**
`EditModel.php:2186-2207` (e-mail administrateur) et `:2296-2313` (e-mail du visiteur) remplacent `{champ}` par la valeur enregistrée dans le modèle de pièces jointes, puis joignent tout chemin existant, sans `is_internal_path`, sans liste d'extensions, sans droit particulier pour modifier le champ (colonnes `email_recipients_attach_uploads` et `email_admin_recipients_attach_uploads`, `form.xml:341,380`). Un champ texte public inséré dans ce modèle permet de joindre n'importe quel fichier lisible par PHP à un e-mail. Équivalent de CVE-2026-156696 (pièces limitées à des documents sûrs).

**C-09 — Import CSV/XLSX : nom de fichier non assaini — P2 — Confirmé (code)**
`StorageModel.php:1331` concatène `$file['name']` dans `JPATH_SITE/tmp/…` sans `File::makeSafe` (l.1533 le fait pour l'extraction d'en-têtes). L'extension finale est contrôlée et les fichiers sont supprimés (`$tmpFiles`), d'où P2.

**C-10 — Captcha Securimage atteignable directement — P1 — Confirmé (code) / Plausible (chemin d'inclusion)**
- `media/images/securimage_show.php` et `media/images/securimage/securimage_show.php` définissent eux-mêmes `_JEXEC` puis démarrent Joomla ; le second est l'URL utilisée (`TemplateRenderService.php:1647`).
- Ils incluent `JPATH_SITE/components/com_contentbuilderng/images/securimage/securimage.php` ; ce dossier n'existe pas dans le dépôt ni dans le paquet 6.1.22.4 (les images sont sous `media/`), l'inclusion échoue donc probablement (avertissement/chemin affiché ou image cassée). À confirmer sur une installation.
- Le paquet embarque `admin/vendor/bgli100/securimage/` (version de 2020) avec ses scripts web `securimage_show.php` et `securimage_play.php`, sans `.htaccess` sur ces fichiers (seul `database/.htaccess` existe). `admin/scripts/prune-securimage-audio.php` ne retire que l'audio.
- `admin/scripts/prune-securimage-audio.php` est livré dans le paquet sans garde `_JEXEC` ni test CLI (P2 : il ne supprime que le dossier audio, puis devient sans effet).

### Sorties et CSV (point 4)

**C-11 — Sens de tri réfléchi sans échappement dans les listes publiques — P0 — Plausible (à reproduire)**
`ListModel.php:151` lit `list[direction]` (seulement `strtolower`) ; il est conservé tel quel dans l'état (`:181-220`, `formsd_filter_order_Dir`) et même en session. Seule la requête SQL le normalise vers `asc`/`desc` (`:606`, variable locale). Le gabarit imprime l'état brut : `site/tmpl/list/default.php:1761-1762` (`value="<?php echo $this->lists['order_Dir']; ?>"`), après copie `HtmlView.php:269`. Une URL `…&list[direction]="><…` peut donc injecter du HTML dans une page publique de liste ; le tri (`list[ordering]`) est, lui, filtré par expression régulière et liste blanche. Correction : normaliser dans `populateState` et échapper dans le gabarit. Reproduire d'abord dans un navigateur isolé avant correction.

**C-12 — Options `allow_raw` / `allow_html` : HTML stocké puis affiché brut — P1 — Confirmé (code)**
Un champ marqué « HTML brut » est enregistré sans filtre (`EditModel.php:1142-1147`, `1455-1458`) puis rendu sans échappement (`TemplateRenderService.php:1042-1043`, `cleanString()` ne masque que `[ ] { } ( ) |` : `TextUtilityService.php:29-36`). Sur un formulaire ouvert aux invités, c'est un XSS stocké par configuration. À documenter, ou à réserver aux champs modifiables par des utilisateurs authentifiés de confiance.

**C-13 — E-mails HTML : `strip_tags` au lieu de l'échappement — P1 — Confirmé (code)**
`TemplateRenderService.php:1215` : en e-mail HTML, la valeur soumise passe par `nl2br(strip_tags(...))` ; `"`, `&` et les `<` isolés ne sont pas échappés, et un `<` non refermé peut tronquer le texte. Équivalent de BFNG 6.1.6 (« afficher le HTML saisi comme texte »). Correction : `htmlspecialchars` puis `nl2br` pour les champs non HTML.

**C-14 — Formules dans les exports — Non concerné (vérifié)**
Seul l'export XLSX existe ; chaque cellule texte est écrite avec `setCellValueExplicit(..., TYPE_STRING)` (`site/tmpl/export/default.php:146,224,267`), donc non interprétée comme formule. Les rares `setCellValue` portent un identifiant entier et un libellé traduit (l.175, 238). Pas de CSV exporté (F-04/F-39 : non concerné). À revérifier si un export CSV est ajouté.

### SQL et redirections (point 5)

**C-15 — SQL — aucun défaut trouvé dans ce qui a été lu — P2 — Confirmé (code) sur l'échantillon**
Les tris admin passent par des listes blanches (`FormsModel.php:238-250`, `UsersModel.php:160-170`) ; les requêtes site/plugins utilisent `quote`, `quoteName`, `bind`, `(int)` (recherche sur toutes les concaténations avec variable dans `site/src`, `plugins`, `admin/src` : aucune non quotée). Les fragments bruts de `admin/src/types/com_contentbuilderng.php` quotent leurs valeurs (l.448-680). Résiduel : `$db->escape()` appliqué à un ORDER BY n'est pas une protection en soi (les listes blanches le sont). Les fichiers `types/*.php` (≈2 800 lignes chacun) n'ont pas été relus ligne à ligne : voir §6.

**C-16 — Redirections — P2 — Confirmé (code)**
Les retours encodés passent par `Uri::isInternal` (`NavigationLinkHelper.php:98-115`, `VerifyModel.php:85-108`, `StorageController.php:539-541`) : pas de redirection ouverte trouvée. Résiduel : `EditController.php:303-305` concatène `title` et `tmpl` (`getString`, non encodés) dans un lien interne ; ils peuvent ajouter des paramètres à une URL du site, sans sortir du domaine.

### Export / import de paquets (point 6)

**C-17 — Export/import de configuration — P1 — Confirmé (code)**
- **Secrets : non concerné** pour l'instant. L'export contient `forms`, `elements`, `list_states`, `storages`, `storage_fields`, `resource_access`, les paramètres du composant (`config.xml` ne définit aucun secret) et, sur demande, le contenu des stockages. Seul `forms.registration_bypass_plugin_params` (JSON libre, `install.sql:386`) pourrait porter des identifiants selon le plugin ; à qualifier.
- Identifiants : import par clé naturelle (`name`) avec table de correspondance des identifiants (`ConfigImportService.php:335-420`, `remapRowsForeignKey`) : non concerné.
- Refus avant création : l'import s'exécute dans une transaction avec retour arrière (l.230-277). Mais un fichier sans `meta.format` est accepté (`AboutController.php:959`, `$format !== ''`), les paramètres du composant sont remplacés sans liste de clés (`ConfigImportService.php:240-249`) et le mode « remplacer » supprime d'abord tout le contenu de la table avant de valider les lignes (l.535-538, couvert seulement par la transaction).
- Un fichier importé écrit du code exécutable : voir C-02 point 3.

### Écrans d'administration sensibles (point 7)

**C-18 — Audit, journal, réparations, export/import : `core.manage` seulement — P1 — Confirmé (code)**
Toutes les tâches de `AboutController` (`getAuthorizedApplication` l.123-129 ; `runAudit` l.767 ; `showLog` l.813 ; `exportConfiguration` l.844 ; `importConfiguration` l.924 ; réparations et `deleteStaleInstallerTemp` l.689) et `ConfigtransferController` n'exigent que `core.manage`. BFNG exige la permission de configuration pour ces écrans (6.1.5). Le visualiseur de journal renvoie le chemin absolu et la fin du fichier (`AboutController.php:1193-1216`). Correction proposée : `core.admin` (ou `contentbuilderng.admin` une fois appliqué, C-02a) pour journal, réparations, export/import.

**C-19 — Tables Joomla sensibles sélectionnables comme source — P1 — Plausible (à qualifier)**
`ExternalTableService.php:20-52` classe `users`, `session`, `user_keys`, `extensions`, `update_sites`… comme tables protégées, mais seulement pour les forcer en lecture seule (`getBytableMode` → 2, l.194-196) : `isSelectable()` (l.120) les accepte, et l'assistant de stockage les propose. Un gestionnaire peut construire une vue (et une sortie API) sur `#__users`, dont le hachage de mot de passe. À qualifier avec l'équipe : refuser ces tables, ou masquer certaines colonnes.

### Erreurs publiques (point 8)

**C-20 — Messages d'exception affichés au visiteur — P1 — Confirmé (code)**
Le trait `SafeErrorMessageTrait` masque les erreurs de base de données côté administration, et l'API publique est propre (`ApiController.php:1122-1150`, détails seulement en débogage de la vue). Côté site, des exceptions brutes sont affichées : `EditController.php:152` (ajax) et `:365`, `ListController.php:151` (`$model->delete()`), `EditModel.php:2542` et `VerifyModel.php:652` (`COM_USERS_DATABASE_ERROR` avec `$e->getMessage()`), `Field/CategoriesField.php:53`. Équivalent de F-38. À remplacer par un message générique et une trace dans `Logger`.

### Limitation anti-abus (point 9)

**C-21 — Pas de limite d'envoi pour les invités — P1 (décision produit) — Confirmé (code)**
CBNG expose des formulaires publics (création par un invité via l'écran d'édition du site, permission « nouveau » frontend). Aucune limite par IP : `VerifyModel.php:179-182` note que l'ancien limiteur a été retiré faute d'être fonctionnel. Seul le vote est limité à une fois par IP et par jour et par enregistrement (`ApiController.php:597-640`). BFNG 6.1.6 ajoute une limite horaire par IP et un compteur des envois bloqués ; c'est une fonctionnalité nouvelle, à décider avant de la porter.

### Autres observations liées

**C-22 — Inscription via vue (`act_as_registration`) — P1 — Plausible (à qualifier)**
`EditModel::register()` (l.2347-2530) crée l'utilisateur sans consulter l'option `allowUserRegistration` de `com_users` (elle ignore la fermeture des inscriptions), sans règles de mot de passe Joomla, et met à jour `#__users` (nom, identifiant, e-mail, mot de passe) directement en SQL pour le propriétaire de l'enregistrement (l.2370-2385), sans mot de passe actuel. Les conflits d'identifiant et d'e-mail sont vérifiés (l.1030-1060), ce qui limite le risque d'usurpation.

**C-23 — Écriture sous `site/` du plugin de téléchargement — P2 — Confirmé (code)**
Le plugin crée des dossiers sous `media/contentbuilderng/plugins/download` à chaque rendu (`ContentbuilderngDownload.php:237-251`) ; sans impact de sécurité direct, signalé pour mémoire.

## 4. Correspondance avec les points BFNG du lot 2

| Point du plan | Verdict CBNG | Constats |
|---|---|---|
| 1 Droits d'accès directs | Concerné (côté administration) ; site couvert par 6.1.23 | C-01, C-02a, C-03 |
| 2 Code exécutable | Concerné : pas de droit « gérer le code » | C-02, C-05 |
| 3 Fichiers téléversés | Largement couvert ; résiduels | C-06 à C-10 |
| 4 Sorties et CSV | XSS réfléchi à vérifier ; e-mails et options HTML ; CSV non concerné | C-11 à C-14 |
| 5 SQL et redirections | Aucun défaut trouvé sur l'échantillon ; résiduel mineur | C-15, C-16 |
| 6 Export/import | Pas de secret identifié ; import = vecteur de code | C-17, C-02 |
| 7 Écrans sensibles | Concerné | C-18, C-19 |
| 8 Erreurs publiques | Concerné | C-20 |
| 9 Limitation anti-abus | Concerné, décision produit | C-21 |

## 5. Backlog priorisé

| Priorité | Constat | Travail après validation | Critère de preuve |
|---|---|---|---|
| P0 | C-11 | Reproduire d'abord le XSS du sens de tri ; normaliser `list[direction]` dans `ListModel` et échapper `lists[...]` dans `list/default.php` | Test négatif : `list[direction]="><script>` n'apparaît pas dans la page ni en session ; tri valide inchangé |
| P0 | C-02 | Décider avec Gilles du droit d'écriture du code (`core.admin` ou `contentbuilderng.admin`) ; le faire porter par vue, éléments, import et copie ; conserver le code déjà stocké | Gestionnaire sans le droit : refus à l'enregistrement et à l'import, code stocké inchangé ; avec le droit : comportement actuel |
| P1 | C-01, C-02a | `core.delete` sur suppression de vue/stockage/enregistrements ; `core.create` sur copie et ajout ; appliquer ou retirer `contentbuilderng.manage` | Compte `core.manage` sans `core.delete`/`core.create` : refus ; test d'architecture sur les contrôleurs |
| P1 | C-03 | Ajouter `checkToken()` à `storagesPublish` | Requête sans jeton refusée |
| P1 | C-05 | Motif strict ou liste fermée pour `type` avant toute inclusion | Valeur `../x` refusée à l'enregistrement et à la lecture |
| P1 | C-06 | Ne plus supprimer un `.htaccess` existant ; défaut cohérent ; ajouter `Require all denied` et signaler Nginx/IIS dans l'audit de protection | Dossier de test : protection conservée à la désactivation ; nouvelle vue protégée |
| P1 | C-08 | Limiter les pièces jointes à des fichiers du dossier de téléversement, `is_internal_path`, extensions sûres | Champ texte contenant `{CBSite}/configuration.php` : non joint |
| P1 | C-07 | Borner le téléchargement au dossier de téléversement de la vue et revérifier la permission en liste | Chemin hors dossier : refus |
| P1 | C-10 | Corriger l'URL d'inclusion du captcha ou retirer les scripts web en doublon ; interdire l'accès direct aux scripts du fournisseur | Appel direct au `securimage_show.php` du fournisseur : refus ; captcha affiché |
| P1 | C-12, C-13 | Échapper les e-mails HTML ; documenter ou restreindre `allow_raw` | Valeur `<b>x</b> & "y"` affichée comme texte dans l'e-mail |
| P1 | C-17, C-18 | Droit de configuration pour audit, journal, réparations, export/import ; liste de clés des paramètres importés ; refuser `meta.format` absent | Compte `core.manage` seul : refus ; fichier malformé refusé avant écriture |
| P1 | C-19 | Décider du traitement des tables sensibles comme source | Table `users` refusée ou colonnes masquées |
| P1 | C-20 | Messages génériques côté site, détail dans `Logger` | Exception simulée : message générique affiché |
| P1 | C-21 | Décision produit : limite horaire par IP des envois invités | Envois bloqués au-delà du seuil, par IP et entre sessions |
| P1 | C-22 | Qualifier `allowUserRegistration` et la politique de mot de passe | Inscription refusée quand `com_users` la ferme |
| P2 | C-09, C-15, C-16, C-23 et script de prune | `makeSafe` à l'import ; encoder `title`/`tmpl` ; retirer `prune-securimage-audio.php` du paquet ou le limiter au CLI | Tests ciblés |

## 6. Limites de l'audit (ce qui n'a pas été vérifié)

- Aucune exécution : pas de Joomla local, pas de test PHPUnit, HTTP ou navigateur ; C-11 en particulier doit être reproduit avant correction.
- Non relus ligne à ligne : `admin/src/types/com_contentbuilderng.php` et `com_breezingformsng.php` (≈2 800 lignes chacun), `ListModel.php`, `TemplateRenderService.php` (hors passages cités), les gabarits de `site/tmpl` et `admin/tmpl` (échappement relu par échantillon : liste, filtres, détails), `StorageWizardService`, `MigrationService`, `script.php`, et les plugins hors `contentbuilderng_download` et le plugin PayPal.
- Les 365 sorties `echo $variable` des gabarits n'ont pas été toutes examinées ; seules celles dérivées d'entrées de requête ont été suivies (tri, filtre, langue, liens).
- Le paquet 6.1.22.4 déjà construit a été consulté pour C-10 ; le contenu du paquet 6.1.23 n'a pas été reconstruit.
- Les journaux et les paramètres des plugins de vérification (`registration_bypass_plugin_params`) n'ont pas été examinés pour y chercher des secrets.

## Annexe A — Hors lot : plugin PayPal de vérification

`plugins/contentbuilderng_verify/paypal/src/Extension/Paypal.php` : la vérification désactive le contrôle du certificat (`CURLOPT_SSL_VERIFYPEER false`, l.227 et 322), ne contrôle ni `payment_status`, ni le destinataire (`receiver_email`/`business`), ni l'unicité de `txn_id`, seulement `mc_gross` et `mc_currency` (l.267, 355). Équivalents de F-05/F-42 de BFNG. À traiter dans un lot paiement distinct si cette vérification est utilisée.
