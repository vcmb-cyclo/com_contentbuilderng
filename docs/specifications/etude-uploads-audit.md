# Étude comparative : uploads et outils d'audit (CBNG / BFNG)

Étude en lecture seule, préparant la décision du lot 4 de `docs/PLAN-REPRISE-BFNG-2026-12.md`.
Aucun code modifié. Tout ce qui suit a été lu dans le code ; ce qui n'a pas pu être vérifié est
marqué **[non vérifié]**. Sources : CBNG (ce dépôt, branche `claude/docs-etude-uploads-audit-74d222`,
commit `cee7a621d`), BFNG (`/home/xavier/workspaces/vcmb/com_breezingformsng`, commit `ab1588f79`).

---

## A. Uploads

### A.1 État CBNG

**Uploader.** CBNG n'utilise **pas** Plupload : aucune occurrence de « plupload » dans le dépôt
(hors le plan de reprise). Il n'y a ni uploader JavaScript, ni envoi par morceaux. Le champ
est un `<input type="file">` HTML natif dans un envoi de formulaire classique
(`admin/src/Service/TemplateRenderService.php:1601`), traité à l'enregistrement dans
`site/src/Model/EditModel.php` (~l. 1203-1375) via `File::upload()`.
→ La ligne du plan « Uploader intégré remplaçant Plupload » est **sans objet** pour CBNG.

**Stockage.** Dossier configurable par formulaire (`upload_directory`) ou par champ
(`options->upload_directory`). Défaut : `media/com_contentbuilderng/upload`
(`FormModel.php:654`, `:1121`). Jetons `{CBSite}` supportés. Le dossier est créé à
l'installation avec un `index.html` vide (`InstallerService::ensureUploadDirectoryExists`,
`script.php:385,555`). Le chemin stocké en base est `{cbsite}/…/nom`.

**Contrôles à l'envoi** (`EditModel.php`) :
- taille maximale par champ (`max_filesize`, suffixes k/m/g) ;
- extensions : liste du champ, sinon liste blanche par défaut `DEFAULT_ALLOWED_UPLOAD_EXTENSIONS`
  (l. 86-95 : documents, images sans SVG, archives, audio/vidéo) ;
- refus des extensions exécutables sur **chaque** segment du nom (`hasExecutableExtension`,
  `MediaHelper::EXECUTABLES` + `InputFilter::FORBIDDEN_FILE_EXTENSIONS`) ;
- nom normalisé (espaces et points → `_`, 100 caractères max, préfixe aléatoire en cas de doublon) ;
- destination validée par `ContentbuilderngHelper::is_internal_path()` (dans le site) ;
- écrase/supprime l'ancien fichier du champ lors d'un remplacement.

**Protection du dossier.**
- Case « Protéger le dossier d'envoi » (`protect_upload_directory`). À l'enregistrement du
  formulaire (`FormModel.php:1163-1194`) : coché → crée `index.html` et `.htaccess` contenant
  `deny from all` ; décoché → **supprime** le `.htaccess`.
- **Incohérence de défaut** : `admin/forms/form.xml:300` met `default="0"`, `install.sql:343` et
  `FormModel.php:655` mettent 1.
- `.htaccess` = `deny from all` seul (syntaxe Apache 2.2 ; fonctionne en 2.4 uniquement avec
  `mod_access_compat`). Pas de règle pour nginx / LiteSpeed.
- Audit « About » : `UploadDirectoryProtectionAuditHelper` repère les dossiers d'envoi
  configurés, existants, internes, dans la racine web et **sans** `.htaccess` ; la réparation
  (`DashboardController::repairUploadDirectoryProtection`, l. 252) écrit un garde **différent**
  (`php_flag engine off`, `RemoveHandler`, `nosniff`) — il empêche l'exécution mais **n'interdit pas
  le téléchargement**. Il n'est écrit que sur décision explicite de l'administrateur. Il ne gère pas
  les chemins à jetons non résolus **[non vérifié en détail]**.
- Pas de protection automatique à la mise à jour (`script.php` ne fait que créer le dossier par défaut).

**Accès invité.** Aucun contrôleur de téléchargement n'existe dans `site/src` (aucune occurrence de
`download`/`readfile`/`Content-Disposition`) : le fichier est donc servi directement par le serveur web
depuis son URL, sauf si `.htaccess` l'interdit. L'accès invité est donc réglé uniquement par le
serveur web, pas par l'ACL de la vue. **[à confirmer par un test manuel dans Joomla]**

**Fragments / nettoyage.** Pas de fragments (pas d'envoi par morceaux). Pas de purge de fichiers
temporaires. Un fichier téléversé dont l'enregistrement échoue ensuite n'est pas retiré
(**[non vérifié]** : la suppression en cas d'échec de validation ultérieure n'a pas été tracée).

**Rejeu d'un envoi échoué.** Non : en cas d'échec, `cb_submission_failed` est posé, un message
d'erreur s'affiche et la valeur du champ est vidée.

**Tests.** `admin/tests/Unit` : aucun test dédié aux extensions refusées ni à la protection du
dossier (seuls `EditModelStoreInvariantsTest` et `AboutRepairWorkflowPresentationTest` touchent
au sujet de loin).

### A.2 État BFNG

(Changelog 6.1.1 → 6.1.6 + code relu.)

- **Uploader intégré** remplaçant Plupload (6.1.2) : `media/…/js/site/quickmode-flash-upload.js`
  (71 l.) côté navigateur ; côté serveur `src/Service/Upload/` (16 classes, ~1500 l.) dont
  `FlashChunkAssembler` (envoi par morceaux, ordre vérifié par décalage, limite de taille,
  nettoyage des morceaux en cas de rejet, chemins confinés au dossier cible).
- **Extensions refusées** : `UploadExtensionPolicy` — refus de tout segment serveur
  (`php\d*`, `phar`, `phtml`, `cgi`, `asp*`, `jsp*`, `sh`…), fichiers serveur (`.htaccess`,
  `.user.ini`, `web.config`, `.env`), programmes (`exe`, `bat`, `jar`…), contenu actif (`html`,
  `svg`, `js`, `xml`… sauf autorisation explicite du champ), caractères de contrôle/bidi/NUL,
  normalisation Unicode NFKC, espaces et points terminaux. Changelog 6.1.1 : « rejette les
  scripts exécutables de tous les champs d'envoi ».
- **Protection du dossier** : `UploadDirectoryProtection` écrit `.htaccess` (Apache 2.4
  `Require all denied` + repli 2.2) et `index.html`, sans jamais écraser un fichier existant.
  6.1.5 : dossier final des envois HTML5 protégé (CVE-2026-156695).
- **Protection à la mise à jour** : `UploadFolderReprotection` (6.1.6) protège les dossiers déjà
  utilisés par les champs d'envoi ; les chemins à jetons ne peuvent pas être connus d'avance : ils sont
  comptés et protégés au prochain envoi ; jamais la racine du site. 6.1.2 : « la mise à jour s'arrête si
  le dossier ne peut pas être protégé ».
- **Nettoyage** : `UploadFileCleaner` supprime les fichiers temporaires de plus de 24 h ;
  6.1.2 : conserve les fichiers de l'ancien dossier et ne retire que les fragments inachevés.
- **Rejeu** (6.1.2) : « retient le formulaire quand un envoi échoue, pour renvoyer ou retirer le
  fichier » ; nouvelle tentative de sauvegarde de l'éditeur après perte de connexion (hors périmètre CBNG).
  **[le mécanisme JS exact de rejeu n'a pas été relu en détail]**

### A.3 Écarts

| Sujet | CBNG | BFNG |
|---|---|---|
| Uploader | `<input type="file">` natif, un envoi POST | uploader JS par morceaux, file d'attente |
| Extensions | liste blanche par défaut + segments exécutables Joomla | politique dédiée (Unicode, serveur, programmes, contenu actif) |
| `.htaccess` | `deny from all` (2.2), supprimé si case décochée | Apache 2.4 + 2.2, jamais écrasé |
| Mise à jour | rien | re-protection des dossiers existants |
| Audit | réparation manuelle, garde différent (anti-exécution) | — (protection à la mise à jour) |
| Fragments | sans objet | assemblage, purge 24 h |
| Rejeu | non | formulaire conservé |
| Défaut case « protéger » | 0 (XML) / 1 (SQL, modèle) : incohérent | — |

### A.4 Ce qui vaut la peine d'être porté

1. **Oui, à faire (faible coût)** : `UploadExtensionPolicy` (confinée, testable) pour remplacer
   `hasExecutableExtension` : ajoute `.htaccess`/`.user.ini`/`web.config`, `.phtml` etc. hors listes
   Joomla, caractères de contrôle, contenu actif.
2. **Oui** : `.htaccess` Apache 2.4 + repli, jamais écrasé ; corriger l'incohérence de défaut de
   `protect_upload_directory` ; ne plus supprimer silencieusement le `.htaccess` lorsque la case est décochée
   (ou le signaler).
3. **Oui, à décider** : re-protection à la mise à jour (`UploadFolderReprotection`) dans `script.php`.
   CBNG a déjà l'audit : la réparation manuelle suffit peut-être ; décision produit.
4. **Non, sans objet** : uploader intégré, fragments, purge 24 h (CBNG n'a pas d'envoi par morceaux).
   À reconsidérer seulement si Gilles veut un envoi de gros fichiers / glisser-déposer.
5. **À voir** : conserver le formulaire après échec d'envoi (rejeu) — gain d'ergonomie ; demande de
   relire comment CBNG réaffiche le formulaire après `cb_submission_failed`.

### A.5 Fichiers touchés (si portage)

`site/src/Model/EditModel.php` (contrôle des extensions), nouveau `site/src/Service/Upload/UploadExtensionPolicy.php`
(+ `UploadDirectoryProtection.php`), `admin/src/Model/FormModel.php` (écriture du `.htaccess`),
`admin/forms/form.xml` (défaut), `admin/src/Helper/Audit/UploadDirectoryProtectionAuditHelper.php`
(réutilise le même garde), `script.php`/`InstallerService.php` (re-protection), langues en-GB/fr-FR/de-DE,
nouveaux tests `admin/tests/Unit`.

### A.6 Risques

- Un `.htaccess` « tout interdit » sur un dossier dont les fichiers sont liés directement **casse les
  téléchargements existants** (voir question 2).
- Politique plus stricte : des formulaires acceptant aujourd'hui `html`, `xml`, `svg` ou `js` doivent
  autoriser ces extensions champ par champ.
- Ne jamais protéger la racine du site ; chemins à jetons non résolvables à la mise à jour.
- nginx : `.htaccess` sans effet ; ne pas affirmer que le dossier est protégé sans ce prérequis.
- Sécurité : tout correctif est soumis à `SECURITY.md` (pas de publication avant correctif privé).

---

## B. Outils d'audit

### B.1 État CBNG

- **Écran** : ContentBuilder NG → À propos → Audit ; **contrôleur** `DashboardController` (1276 l.) :
  `runAudit` (l. 760), 12 actions de réparation (`repairAuditIssue`, `repairLegacyStorageIndexes`,
  `repairUploadDirectoryProtection`, `repairMissingStorageTable`, `repairFormThemePlugin`,
  `repairFormEditableTemplate`/`DetailsTemplate`/`Templates`, `repairFormUnknownMarker`,
  `repairGeneratedArticleCategories`, `repairDebugMode`, `deleteStaleInstallerTemp`), journal
  (`showLog`), export/import de configuration.
- **Collecte** : `Helper/DatabaseAuditHelper.php` (378 l.) + 19 aides dans `Helper/Audit/` (~4 500 l.)
  construisent un rapport (`DatabaseAuditReportBuilder`). Contrôles : index en double, tables et vues
  historiques, **collations** de tables, de colonnes et collations mixtes (`EncodingAuditHelper`,
  cible `utf8mb4_0900_ai_ci`, repli `utf8mb4_general_ci`), colonnes d'audit manquantes, **doublons de
  plugins/extensions** (`PluginExtensionDedupHelper`), synchronisation des champs BF, menus, permissions
  frontend, références d'éléments, doublons d'enregistrements, orphelins, dates, types de colonnes,
  index de stockage, protection des dossiers d'envoi, catégories d'articles générés, mode débogage,
  fichiers de langue et dossiers temporaires d'installation périmés, audits par formulaire.
- **Réparation** : workflow `RepairWorkflowService` — audit en lecture seule, puis étape par étape :
  **Réparer** ou **Ignorer**, jamais automatique (`docs/specifications/about-audit-repair.md`).
  Réparation des collations incluse (`PackedDataMigrationHelper::repairTableCollationsStep`).
- Tests : `AboutRepairWorkflowPresentationTest`, `AboutImportSelectionTest`.
- **Pas d'audit « bibliothèques »** : CBNG n'a pas d'écran scripts/pièces/règles d'intégration de type
  BFNG ; le plus proche est la vérification des plugins/extensions. **[CBNG n'a pas de bibliothèques
  équivalentes : à confirmer avec Gilles]**

### B.2 État BFNG

- `Service/DatabaseAuditService.php` (1475 l.) : collecte lecture seule : tables manquantes ou en trop,
  colonnes manquantes, **collations table / colonne + histogramme**, index en double, orphelins (éléments,
  enregistrements, sous-enregistrements, valeurs) avec **prévisualisation de réaffectation**, fichiers de
  langue périmés, dossiers temporaires, menus, **extensions en double ou héritées** (hors gabarits Joomla),
  **formulaires en double**, **éléments de bibliothèque en double**, formulaires en mode débogage,
  éléments mis à la corbeille.
- `Service/DatabaseRepairService.php` (1053 l.) : **réparation ciblée** par sélection (jetons) :
  `repairTableCollations`, `repairColumnCollations`, `repairDuplicateIndexes`, `deleteOrphan*`,
  `reassignOrphanValues*`, `deleteStaleInstallerTemp`, `removeLegacyExtensions`,
  `deleteLegacyBreezingformsTable`.
- Écrans : Extensions (tri, changelog, désinstallation), Bibliothèques (scripts, pièces, règles, nombre
  d'usages), outil de réparation des validations d'entrée cachées (aperçu + sauvegarde privée +
  restauration) ; écrans protégés par la permission de configuration (6.1.5).

### B.3 Écarts

| Sujet | CBNG | BFNG |
|---|---|---|
| Nombre de contrôles | plus large (menus, permissions, articles générés, données packées…) | plus étroit, mais avec bibliothèques et extensions |
| Collation | audit + réparation d'étape | audit + histogramme + réparation **par sélection** |
| Réparation | workflow séquentiel Réparer/Ignorer | sélection ciblée (cases à cocher / jetons) |
| Orphelins | détection + réparation | + aperçu de réaffectation |
| Extensions | doublons de plugins seulement | liste complète, tri, changelog, désinstallation, retrait des héritées |
| Bibliothèques | aucune | doublons, usages, manque nommé |
| Sauvegarde avant réparation | **[non vérifié]** | sauvegarde privée + restauration (outil de validations) |

### B.4 Ce qui vaut la peine d'être porté

CBNG a déjà la plupart des contrôles. À étudier, par valeur décroissante :
1. **Sélection ciblée** des réparations de collation et d'index (au lieu d'une étape globale) — utile pour
   les grosses tables ; garder la spécification existante (Réparer/Ignorer) et ajouter une sélection.
2. **Aperçu de réaffectation des valeurs orphelines** avant réparation.
3. **Écran Extensions** (liste, changelog, retrait des extensions héritées) : à décider selon le besoin ;
   CBNG possède déjà la déduplication de plugins.
4. Audit « bibliothèques » : **non** tant que CBNG n'a pas d'équivalent.
5. Histogramme de collations (CBNG détecte déjà les collations mixtes) : cosmétique.

### B.5 Fichiers touchés (si portage)

`admin/src/Controller/DashboardController.php`, `admin/src/Helper/Audit/EncodingAuditHelper.php`,
`DuplicateIndexAuditHelper.php`, `Service/RepairWorkflowService.php`, `View/Dashboard/HtmlView.php`
et son gabarit, langues, `docs/specifications/about-audit-repair.md`, tests `admin/tests/Unit/Controller`.

### B.6 Risques

- `DashboardController.php` porte des modifications locales à part (signalées par le plan) : ne pas y toucher
  avant leur intégration.
- Réparer une collation modifie des tables de données utilisateur : exiger sauvegarde, jetons liés à la
  table et au jeu de caractères, vérification MariaDB/MySQL (`utf8mb4_0900_ai_ci` n'existe pas en MariaDB :
  repli déjà présent).
- Dupliquer deux services d'audit (BFNG monolithique vs CBNG en aides) : ne pas copier les fichiers tels quels.
- Respect de la charte (vert = succès uniquement, texte en plus de la couleur).

---

## C. Étapes livrables proposées

1. **Sécurité des uploads** (RC unique) : `UploadExtensionPolicy`, tests, défaut de la case « protéger »,
   `.htaccess` 2.4. Candidate à la sécurité → `SECURITY.md`.
2. **Re-protection à la mise à jour** + alignement du garde de l'audit sur celui du formulaire (si décidé).
3. **Audit** : réparation ciblée des collations/index avec sélection, puis aperçu de réaffectation.
4. **Optionnel** : écran Extensions ; rejeu après échec d'envoi.

Vérification : un seul contrôle local ciblé par RC (tests unitaires du service), reste en CI ;
tests manuels Joomla (téléversement invité, téléchargement, dossier protégé) à faire par Gilles.

## D. Questions de décision pour Gilles

1. Un invité doit-il pouvoir **télécharger** un fichier téléversé ? (Aujourd'hui : accès direct par URL
   quand le dossier n'est pas protégé ; protégé : plus aucun accès direct, et il n'existe pas de
   contrôleur de téléchargement.)
2. Faut-il un contrôleur de téléchargement soumis à l'ACL de la vue ? (Prérequis si le dossier est fermé.)
3. Case « protéger le dossier » : défaut 1 ou 0 ? Que faire du `.htaccess` à la décochage ?
4. Remplacer `hasExecutableExtension` par une politique complète (BFNG) ? Accepter que `html`/`svg`/`xml`
   deviennent refusés par défaut ?
5. Protéger automatiquement les dossiers existants à la mise à jour, ou garder la réparation manuelle ?
6. Un envoi par morceaux / glisser-déposer a-t-il un intérêt pour les utilisateurs CBNG ?
7. Audit : veut-on la sélection ciblée des réparations, ou le workflow séquentiel suffit-il ?
8. Écran Extensions et audit des bibliothèques : hors périmètre ?

## E. Points non vérifiés

- Comportement réel du téléchargement d'un fichier téléversé en invité (aucun test Joomla local : voir
  la mémoire « Joomla local non déployé »).
- Nettoyage d'un fichier téléversé quand la validation échoue ensuite.
- Mécanisme JS exact du rejeu BFNG et ses limites.
- Existence d'une sauvegarde avant réparation dans l'audit CBNG.
