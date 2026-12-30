# Étude : Plupload et composants tiers de téléversement (CBNG)

Étude en lecture seule (lot 4 de `docs/PLAN-REPRISE-BFNG-2026-12.md`), branche `gil_6.1.25`.
Aucun code modifié. Ce qui n'a pas été vérifié est marqué **[non vérifié]**.

## 1. Conclusion

**CBNG n'utilise pas Plupload, ni aucun autre composant tiers de téléversement.** La ligne du plan
« Uploader intégré remplaçant Plupload » est sans objet : rien à remplacer, rien à supprimer.

## 2. Ce qu'a fait BreezingForms NG (`/home/xavier/workspaces/vcmb/com_breezingformsng`)

- Commit `096ff4146` (3 déc. 2026, réf. #311, #248) : « remplacer Plupload et mOxie par un envoi
  écrit dans le projet ». 48 fichiers, +1245 / −17983 lignes.
- Nouveau : `media/…/js/site/quickmode-upload.js` (419 lignes) : envoi par morceaux, progression,
  vignettes, annulation, mêmes réglages de champ et mêmes points d'accroche. Côté serveur : extension
  contrôlée dès le premier morceau, accusé de réception, retrait d'un fichier protégé par un ticket.
- Retirés : `plupload.js` (4388 l.), `moxie.js` (11718 l.), `quickmode-plupload-compat.js`, huit
  constructeurs de scripts PHP, et ils sont aussi retirés des sites à l'installation. Avant :
  `f38fe8c52` (runtimes Flash/html4), `ebebfc3ac` (binaire `Moxie.swf`, ~27 Ko), `47c009c48`
  (dernier fichier Flash).
- Gains documentés (`docs/maintenance/js-libraries-migration-plan.md`) : **licence** (en-tête AGPLv3
  dans un composant GPL-2.0-or-later, motif principal), **taille** (~16 100 lignes JS tierces en
  moins), **dépendances** (0 bibliothèque d'envoi), correction d'une erreur 404 quand la page
  d'accueil est une autre vue. Sécurité : seul avis trouvé, CVE-2021-23562 (Plupload < 2.3.9), qui
  **ne visait pas** la version embarquée (3.1.2) ; l'avis n'était donc pas le moteur du remplacement.

## 3. Inventaire CBNG

- `grep -ril plupload` hors `vendor`, `node_modules`, `build`, `.git` : **seulement** deux fichiers
  de documentation (`docs/PLAN-REPRISE-BFNG-2026-12.md`, `docs/specifications/etude-uploads-audit.md`).
  Aucun fichier de code, gabarit, ressource ou entrée de `media/joomla.asset.json`.
- Autres bibliothèques d'envoi (dropzone, fineuploader, uppy, filepond, blueimp, resumable, flow,
  moxie, webuploader) : aucune. Seule occurrence : un mot dans
  `media/images/securimage/words/words.txt` (liste de mots du captcha, sans rapport).
- `package.json` : seulement stylelint (outil de CI, non livré). `media/js` = 340 Ko, entièrement
  propre au projet (aucune bibliothèque tierce d'envoi). Poids Plupload dans le paquet : **0**.
- Version Plupload embarquée : sans objet. Vulnérabilités : sans objet.
- Seule bibliothèque tierce côté médias : Securimage (captcha, `media/images/securimage`, 348 Ko) :
  hors sujet du téléversement.

## 4. Chemin de traitement actuel (aucun JavaScript d'envoi)

Quatre points d'entrée, tous des `<input type="file">` natifs dans un formulaire `multipart/form-data`
classique :

| Point d'entrée | Rendu | Traitement |
|---|---|---|
| Champ « upload » d'un formulaire (site) | `admin/src/Service/TemplateRenderService.php:1629` ; formulaire `site/tmpl/edit/default.php:1069` (et 1076, 1261, 1297) | `site/src/Model/EditModel.php` (~l. 1217-1375), `File::upload()` l. 1368 |
| Import CSV/Excel d'un stockage (admin) | `admin/layouts/storage/information_tab.php:174,345` | `StorageController` (`checkToken`, l. 165/571), `StorageModel` l. 1338/1544 |
| Import de jeux de titres (admin) | `admin/tmpl/titlesets/default.php:129` | `TitlesetController::importFiles` l. 135 |
| Import de configuration (admin) | `admin/tmpl/configtransfer/default.php:273` | `DashboardController` ~l. 943 |

Contrôles côté site (`EditModel`) : taille maximale par champ ; liste d'extensions du champ, sinon liste
blanche par défaut ; refus des extensions exécutables sur chaque segment du nom
(`MediaHelper::EXECUTABLES` + `InputFilter::FORBIDDEN_FILE_EXTENSIONS`) ; nom normalisé ; destination
validée interne au site. Import CSV : extension limitée à `csv`, `xlsx`, `xls`
(`StorageModel.php:1329`), jeton CSRF vérifié.
La protection du dossier d'envoi (`.htaccess`, incohérences de défaut) est détaillée dans
`docs/specifications/etude-uploads-audit.md` (A.1) : non répétée ici.

Non vérifié : les droits (ACL) exacts appliqués avant l'envoi côté site (la vérification de jeton et
les droits du contrôleur d'enregistrement n'ont pas été tracés ligne à ligne) ; le comportement réel dans
un Joomla en marche (CBNG n'est pas déployé localement).

## 5. Recommandation

1. **Garder** l'état actuel : champ natif, aucune bibliothèque tierce. Rien à supprimer (pas de code mort
   Plupload). Marquer la ligne du lot 4 comme « sans objet » dans le plan.
2. **Ne pas** porter l'uploader BFNG tel quel : il répond à un besoin (gros fichiers, progression,
   vignettes, reprise) que CBNG ne formule pas et ajouterait ~1500 lignes serveur + 419 JS à maintenir.
   À reconsidérer seulement si des utilisateurs réclament la progression ou de gros fichiers.
3. Les vrais sujets, déjà relevés par l'étude voisine, sont ailleurs : protection du dossier d'envoi
   (défaut incohérent 0/1, `.htaccess` Apache 2.2 seulement, rien pour nginx), absence de protection à la
   mise à jour, absence de tests sur les extensions refusées. Ce sont les emprunts utiles à BFNG
   (`UploadExtensionPolicy`, protection à la mise à jour), plus rentables que l'uploader.

Risques : aucun à ne rien faire côté Plupload. Le risque réel est l'accès direct aux fichiers téléversés
si le serveur web ne bloque pas le dossier (aucun contrôleur de téléchargement).
