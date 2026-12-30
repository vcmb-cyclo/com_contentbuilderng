# Étude de faisabilité — « Enregistrer et fermer », récapitulatif d'installation, lecteur XML

Lot 4 du plan `docs/PLAN-REPRISE-BFNG-2026-12.md` (et point 3.3 / 3.4). Étude en lecture seule : aucun code modifié.
Dépôts lus : CBNG (branche `gil_6.1.24`, version publiée 6.1.23) et BFNG (`/home/xavier/workspaces/vcmb/com_breezingformsng`, `main`).
Règle de lecture : tout ce qui est affirmé a été vérifié dans le code ou dans le paquet Joomla 6.0.0 local ; ce qui ne l'est pas est marqué « non vérifié ».

## Synthèse

| Sujet | Verdict |
|---|---|
| (a) Enregistrer et fermer | Déjà présent sur les 3 éditeurs principaux de CBNG (vue, stockage, jeu de titres) grâce au bouton natif Joomla. Manquent : l'écran **Utilisateur** et la fenêtre **Options de l'élément**. Petit chantier, 0 clé de traduction pour l'écran Utilisateur. |
| (b) Récapitulatif d'installation | CBNG n'utilise **pas** `echo` : tout passe déjà par la file de messages Joomla, donc la cause du défaut corrigé dans BFNG (écran perdu à la redirection) n'existe pas. Mais CBNG n'a **pas d'écran récapitulatif** (version, extensions, nouveautés) : le « porter » est un vrai ajout, pas un correctif. |
| (c) Lecteur XML commun | **Pas justifié** : CBNG ne lit que des manifestes d'extension locaux (4 appels, aucun import ni export XML). Les tests de caractérisation de BFNG portent sur un moteur de notification propre à BFNG. |

---

## (a) « Enregistrer et fermer » dans les éditeurs d'administration

### Comment BFNG l'a fait

- Commit `c667a3bdf` (26/12/2026), annoncé dans `CHANGELOG.md` 6.1.6-RC3 (« Save and Close under Save on the response, script, piece, integration rule and form editor screens ») puis 6.1.6.
- Écrans Enregistrement, Script, Pièce, Règle d'intégration (`src/View/{Record,Script,Piece,Integrator}/HtmlView.php`) : le bouton unique « Appliquer » est remplacé par un bouton scindé natif :
  `$toolbar->dropdownButton('save-group')->configure(fn (Toolbar $bar) => [$bar->apply('x.apply'), $bar->save('x.save')])`.
- Éditeur de formulaire (QuickMode, enregistrement par AJAX) : `QuickmodeHtml.php:273` ajoute `$childBar->save('save_close')` ; trois fichiers JavaScript ajustés (`quickmode-app.js`, `quickmode-save.js` avec un drapeau `closeWhenSaved`, `quickmode-form-dirty.js` pour griser « Enregistrer et fermer » comme « Enregistrer » sans modification).
- Aucune clé de traduction ajoutée : le libellé vient de Joomla. **Vérifié dans Joomla 6.0.0** (`administrator/language/en-GB/joomla.ini`) : `JTOOLBAR_APPLY="Save"`, `JTOOLBAR_SAVE="Save &amp; Close"`, `JTOOLBAR_SAVE_AND_NEW`, `JTOOLBAR_SAVE_AS_COPY`, `JTOOLBAR_CLOSE`.
- Le bouton « Fermer » devient `JTOOLBAR_CLOSE` quand l'élément est déjà enregistré, `JTOOLBAR_CANCEL` sinon (Script, Intégrateur, Menu).

### État de CBNG, écran par écran

Dans `ToolbarHelper::saveGroup`, la clé `save` porte `JTOOLBAR_SAVE` (« Enregistrer et fermer ») et `apply` porte `JTOOLBAR_APPLY` (« Enregistrer »), vérifié dans le source de Joomla 6.0.0 (`ToolbarHelper.php:703-710`). Un écran qui déclare `apply` + `save` a donc déjà « Enregistrer et fermer ».

| Écran | Fichier de barre d'outils | Boutons | Enregistrer et fermer ? |
|---|---|---|---|
| Vue (`form`) | `admin/src/View/Form/HtmlView.php:233-239` | `saveGroup` : apply, save, save2new ; `cancel('form.cancel', 'JTOOLBAR_CLOSE')` (l. 429) | **Oui** (`form.save`, redirige vers la liste ; vers l'assistant si `wizard=1`, `FormController.php:175-186`) |
| Stockage (`storage`) | `admin/src/View/Storage/HtmlView.php:357-382` | `dropdownButton('save-group')` : apply, save, save2new (pas de save2new depuis l'assistant) | **Oui** (aide-bulle `COM_CONTENTBUILDERNG_STORAGE_SAVE_TIP` = « Save this storage and close. ») |
| Jeu de titres (`titleset`) | `admin/src/View/Titleset/HtmlView.php:65-71` | `saveGroup` : apply, save, save2copy | **Oui** (`titleset.save` → `saveAndRedirect(false)` → liste des jeux de titres, `TitlesetController.php`) |
| Utilisateur (`user`) | `admin/tmpl/user/default.php:37-43` | Deux `<input type="button">` dans le gabarit, `btn-primary w-25`, libellés `COM_CONTENTBUILDERNG_SAVE` / `_CANCEL`. Aucun bouton dans la barre Joomla ; `User/HtmlView.php:70` ne pose que le titre | **Non au sens natif** : « Enregistrer » ferme déjà (`UsersController::save`, redirection vers la liste) mais il est mal nommé, et « Appliquer » n'est pas proposé alors que `UsersController::apply()` existe (l. 253) |
| Options de l'élément (`elementoptions`) | `admin/tmpl/elementoptions/default.php:200` | Un seul bouton « Enregistrer » dans la fenêtre modale (`tmpl=component`, iframe `#text-type-modal`) ; `elementoptions.save` revient sur la même fenêtre (`ElementoptionsController.php:92-119`) | **Non** : la fermeture se fait par la croix de la modale |
| Assistant de stockage (`storagewizard`) | `Storagewizard/HtmlView.php:195-201` | Boutons d'étape (`Joomla.submitbutton`) | Sans objet (flux en étapes) |
| Éditeur de fiche côté site (`edit`) | `site/tmpl/edit/default.php` | « Enregistrer » (`edit.save`, ferme vers la liste), bouton « Paramètres de l'article » (`edit.apply`) | Hors périmètre « administration » ; déjà couvert par `admin/tests/Unit/View/EditSaveCloseTest.php` |

Les écrans de liste, Verify, About et Configtransfer ne sont pas des éditeurs.

### Charte et patterns natifs

- `docs/specifications/frontend-graphic-charter.md` régit les barres d'actions **Liste, Détail et Éditer côté site** (style `btn btn-sm btn-outline-secondary`). Elle ne couvre pas l'administration : les écrans ci-dessus relèvent des patterns d'administration Joomla 6 (barre d'outils native, bouton scindé). Si Gilles veut un bouton « Enregistrer et fermer » dans l'éditeur côté site, la charte s'applique (style neutre) ; `edit.save` ferme déjà.
- `AGENTS.md` : préférer les patterns natifs ; garder un repli sans AJAX. Les boutons de barre Joomla soumettent le formulaire sans AJAX ; seule la modale Options de l'élément dépend du JavaScript (elle n'a pas d'équivalent sans JavaScript aujourd'hui).

### Écarts CBNG ↔ BFNG

1. Écran Utilisateur : pas de bouton scindé natif, boutons dans le gabarit (BFNG n'a pas d'équivalent d'écran).
2. Options de l'élément : pas de « Enregistrer et fermer » (BFNG a un éditeur QuickMode très différent ; l'élément s'y édite autrement).
3. Griser « Enregistrer et fermer » sans modification (BFNG, `quickmode-form-dirty.js`) : CBNG a un suivi de modification propre au stockage (`admin/tmpl/storage/default.php:285-300`, `cbAnimateSaveButton`) qui cible déjà les boutons `save-group-children-*`. Le comportement de l'éditeur de vue n'a pas été examiné.

### Fichiers touchés si on y va

| Étape | Fichiers |
|---|---|
| A1. Écran Utilisateur dans la barre native (apply + save, Fermer) | `admin/src/View/User/HtmlView.php`, `admin/tmpl/user/default.php` (retirer les deux boutons), `admin/src/Controller/UsersController.php` (vérifier la redirection de `apply`, qui ajoute `task=User.edit&joomla_userid=`), un test d'une ligne dans `admin/tests/Unit/View/` sur le modèle de `EditSaveCloseTest.php`. **Traductions : aucune** (clés `JTOOLBAR_*` de Joomla). |
| A2. Options de l'élément (modale) | `admin/tmpl/elementoptions/default.php` (second bouton), `admin/src/Controller/ElementoptionsController.php` (nouvelle tâche ou paramètre `close=1`), `admin/tmpl/form/edit_footer_scripts.php` et/ou `media/js/form-edit-init.js` (le message `cbElementOptionsView` envoyé par la fenêtre existe déjà, l. 21 ; il faudrait un message de fermeture), test. **Traductions : 1 nouvelle clé** (ex. `COM_CONTENTBUILDERNG_SAVE_AND_CLOSE`) dans `admin/language/en-GB/com_contentbuilderng.ini`, `admin/language/fr-FR/com_contentbuilderng.ini` et `admin/language/de-DE/com_contentbuilderng.ini`, libellés alignés, français avec espaces insécables fines. |
| A3. Contrôle de non-régression | Éditeurs Vue/Stockage/Jeu de titres : ne rien changer ; vérifier à la main dans Joomla le libellé « Enregistrer et fermer » et la sortie vers l'assistant (`wizard=1`). Test manuel nécessaire : le Joomla local n'est pas déployé (`localhost:9080` injoignable, voir la mémoire du projet). |

### Risques

- A2 : la fenêtre modale charge une page `tmpl=component` dans une iframe ; fermer depuis l'iframe suppose un `postMessage` vers la page parente ; à tester à la main (non automatisable ici).
- A1 : le champ caché `task` du formulaire et le jeton CSRF sont aujourd'hui posés par le gabarit ; en passant par la barre Joomla, vérifier que `Joomla.submitbutton` et le formulaire `adminForm` du gabarit sont bien reliés.
- Risque de régression des menus : `AGENTS.md` impose de ne pas toucher aux comportements de menu validés (6.1.10-RC06) ; ces écrans n'en font pas partie.

### Questions pour Gilles

1. L'écran Utilisateur passe-t-il à la barre native (Enregistrer / Enregistrer et fermer / Fermer) ? 
2. Faut-il un « Enregistrer et fermer » dans la fenêtre Options de l'élément, ou la croix suffit-elle ?
3. Les trois éditeurs principaux ont déjà le bouton : l'annoncer dans le journal des modifications est-il utile (rien de nouveau pour l'utilisateur) ?

---

## (b) Récapitulatif d'installation conservé après redirections et mises à jour groupées

### Comment BFNG l'a fait

- 6.1.5 : écran récapitulatif ajouté (commit `40d548fa3`), rendu par `InstallSummary::render()` (`administrator/components/com_breezingformsng/src/Service/InstallSummary.php`) : logo et version, extensions installées avec état, nouveautés lues dans `com_breezingformsng_changelog.xml`, liens (formulaires, exemples, site, support).
- Défaut : l'écran était **écrit avec `echo`** sous le message de Joomla ; une redirection Joomla ou une seconde installation dans une mise à jour groupée le faisait disparaître.
- Correctif : commit `7a79120b2` (PR #429, 24/12/2026), publié dans 6.1.6-RC1 puis 6.1.6 :
  - `script.php:5201` `showInstallSummary()` : `$app->enqueueMessage($summary, 'message')` au lieu de `echo` ; la file de messages Joomla est conservée en session.
  - Sortie uniquement en administration et en `format=html` (jamais de HTML vers la ligne de commande ou le JSON).
  - Chargement explicite du fichier `InstallSummary.php` (`require_once`) et rechargement de la langue : pendant une mise à jour, le chargeur automatique et les chaînes sont ceux de la version précédente.
  - En cas d'échec : avertissement `COM_BREEZINGFORMSNG_INSTALL_SUMMARY_UNAVAILABLE` (1 clé × 8 langues).
  - Règle de protection ajoutée à `AGENTS.md` ; test `tests/Administrator/InstallSummaryTest.php`, test de bout en bout `tests/E2E/installer-summary.spec.mjs` (+ `installer-summary-fixture.php`), `scripts/joomla-e2e.sh` et workflow `build-package.yml` ajustés.
- Le changelog 6.1.6-RC3 ajoute : plus de bouton « Open forms », boutons de même taille (commits `2a9f7dc5c`, `f2e2700e9`).

### État de CBNG

- `script.php` (2 480 lignes) ne contient **aucun `echo`** ; tous les messages passent par `Factory::getApplication()->enqueueMessage(...)` via `log()` (`script.php:761-785`). Le défaut « écran perdu à la redirection » n'existe donc pas en l'état.
- Message de fin (`postflight`, l. 470-495) : ligne `[OK] ContentBuilder NG update finished. <date> <fuseau>. Duration: …` + rappel d'audit avec lien vers `view=dashboard#cb-audit-section` (`COM_CONTENTBUILDERNG_INSTALLATION_AUDIT_REMINDER`). Plus, à la mise à jour, « Updated shipped plugins/scripts » (l. 1576) et les avertissements de migration des menus (l. 2110). Test de caractérisation existant : `admin/tests/Unit/Installer/UpdateSummaryLogTest.php`.
- Il n'y a **pas** de récapitulatif structuré (version, extensions et état, nouveautés, liens). Aucune classe `InstallSummary` dans `admin/src/Service`.
- `loadComponentLanguage()` (l. 789) existe et est appelé avant le message final : le principe « recharger la langue de la nouvelle version » est déjà appliqué.
- Pas de garde `format=html` : `log()` met en file sans tester le contexte (le comportement en ligne de commande ou en JSON n'a pas été examiné : non vérifié).
- **Le fichier de changelog n'est pas livré dans le paquet** : `scripts/build-package.sh:28-33` ne copie que `admin`, `site`, `media`, `plugins`, `contentbuilderng.xml` et `script.php` ; `com_contentbuilderng_changelog.xml` est à la racine du dépôt (et lu à distance par `<changelogurl>`). BFNG, lui, le livre et le valide (`build-package.sh:32,51`, `validate-package.sh:15`).
- Le fichier `com_contentbuilderng_changelog.xml` utilise les catégories `security`, `fix`, `change`, `note` (vérifié sur 6.1.23) ; `InstallSummary::CATEGORIES` de BFNG attend `security`, `addition`, `change`, `fix` : les catégories ne sont pas alignées.
- Perte réelle en mise à jour groupée côté Joomla : **non vérifiée** (pas de Joomla local de test déployé).

### Écarts

| Élément | BFNG | CBNG |
|---|---|---|
| Récapitulatif structuré | Oui | Non (lignes de journal affichées) |
| Mécanisme de livraison | File de messages, garde `format=html` | File de messages, sans garde |
| Message d'échec d'affichage | Oui | Non (le `catch` de `log()` ignore l'échec) |
| Nouveautés lues dans le paquet | Oui (XML livré) | Impossible : XML non livré |
| Tests | Unitaire + e2e installation | Test de texte sur `script.php` |
| Règle de protection dans `AGENTS.md` | Oui | Non |

### Options et fichiers touchés

- **B0 — Ne rien porter** : le défaut corrigé n'existe pas dans CBNG. Option légitime.
- **B1 — Protéger l'existant (petit)** : ajouter la garde `format=html` et un test, noter la règle dans `AGENTS.md`. Fichiers : `script.php`, `AGENTS.md`, un test dans `admin/tests/Unit/Installer/`. Traductions : aucune.
- **B2 — Parité avec BFNG (moyen)** :
  - `admin/src/Service/InstallSummary.php` (nouveau, en s'inspirant de la classe BFNG) ; `script.php` (nouvelle méthode ; chargement explicite du fichier pour la mise à jour).
  - Livrer `com_contentbuilderng_changelog.xml` : `scripts/build-package.sh`, `scripts/validate-package.sh`, et aligner les catégories (`note` / `addition`).
  - Traductions : environ 8 clés (titres de sections, états Activé/Désactivé, catégories, boutons, message d'échec) dans `admin/language/en-GB/com_contentbuilderng.ini`, `fr-FR/…` et `de-DE/…`.
  - Tests : unitaire du rendu ; test e2e d'installation possible seulement quand le Joomla local sera déployé (`scripts/joomla-install-smoke.sh` existe).
  - Reprendre dans BFNG les bonnes pratiques : boutons de même taille, pas de bouton « Open forms ».

### Risques

- Le rendu HTML passe par `enqueueMessage` : tout texte venant du changelog doit être échappé (BFNG échappe avec `htmlspecialchars`).
- Pendant une mise à jour, le chargeur automatique est celui de la version précédente : sans chargement explicite, une nouvelle classe de service est introuvable (c'est la raison du `require_once` de BFNG).
- Les nouveautés de CBNG sont publiées en anglais ; BFNG marque ces lignes `lang="en"`.
- Ajouter le XML au paquet : `validate-package.sh` doit le prévoir (comme BFNG).

### Questions pour Gilles

1. Le récapitulatif structuré a-t-il une valeur pour les administrateurs de CBNG, ou le message actuel (journal + rappel d'audit) suffit-il ? (B0 / B1 / B2)
2. Si B2 : livrer le changelog dans le paquet est-il accepté, et aligne-t-on `note` sur `addition` ?
3. Le rappel d'audit doit-il rester dans le récapitulatif ?

---

## (c) Tests de caractérisation et lecteur XML commun

### BFNG

- `627244b3f` (28/12/2026) : tests de caractérisation de l'envoi des notifications (`tests/Site/Service/Notification/NotificationEngineBehaviorTest.php`, son script d'appui `fixtures/notification-engine.php`) et du stockage des envois (assertions ajoutées à `tests/E2E/mcp-endpoint.spec.mjs`). Ils figent le comportement **avant** un refactor du moteur de notification.
- `95fa1d0c2` (28/12/2026) : `src/Service/LegacyXmlReader.php` (`parse()` : `LIBXML_NONET | LIBXML_NOCDATA`, sans expansion d'entités, erreur avec numéro de ligne ; `text()` : décodage des échappements `\x2C`, suppression des octets NUL) + `tests/Administrator/Service/LegacyXmlReaderTest.php` et `RecordExporterXmlTextTest.php`. Raison d'être : les paquets XML de l'ancien BreezingForms/FacileForms (export et import hérités). Ce lecteur est utilisé uniquement dans les tests dans l'état actuel du dépôt (aucun appel hors tests trouvé).

### CBNG : lectures XML

Recherche sur `admin/src`, `admin/layouts`, `admin/tmpl`, `site/src`, `plugins`, `script.php`, `scripts` (hors `vendor` et tests) :

| Lieu | Usage | Particularités |
|---|---|---|
| `script.php:1723` | version du manifeste installé (`simplexml_load_file`, avec `@`) | essai/capture, version vide = écart |
| `admin/src/View/Dashboard/HtmlView.php:292` | version, date, auteur… du manifeste `contentbuilderng.xml` | aucun drapeau libxml, pas de gestion d'erreur |
| `admin/src/Service/PluginInstallerService.php:854` et `:882` | version et recherche du manifeste d'un greffon (`glob *.xml`) | `try/catch \Throwable` |
| `admin/layouts/form/advanced_options.php:474,493` | `new SimpleXMLElement` sur une chaîne **constante** pour construire un champ de formulaire | pas une lecture de fichier |
| `site/src/Field/CbmenuresetField.php:41`, `MenuoverrideresetField.php:19` | `$this->form->getXml()` (API native Joomla) | pas une lecture de fichier |
| `site/src/Service/EditorialCardService.php:31` | `DOMDocument` sur du HTML (`LIBXML_NONET`) | pas du XML |

- Aucun import ou export XML de données dans CBNG ; l'échange de configuration s'appuie sur JSON (`ConfigExportService.php`, `ConfigImportService.php`).
- Conclusion : la lecture est **dispersée mais minimale** (4 lectures de manifeste, 3 variantes de gestion d'erreur). Le lecteur BFNG répond à un besoin (paquets hérités) que CBNG n'a pas ; le porter tel quel n'apporterait rien.
- Option modeste : un petit assistant de lecture de manifeste (version, nom racine) pour les 4 appels, avec test. Fichiers : nouveau `admin/src/Service/ManifestReader.php`, `script.php` (qui s'exécute avant le chargement du composant, donc un assistant externe y est risqué : à éviter), `About/HtmlView.php`, `PluginInstallerService.php`. Gain faible, risque moyen sur `script.php`. Non recommandé.
- Tests existants sur ces fichiers : `admin/tests/Unit/Manifest/VersionConsistencyTest.php`, `admin/tests/Unit/Installer/CanonicalComponentManifestTest.php`, `admin/tests/Unit/Service/PluginInstallerServiceTest.php`.

### CBNG : tests de caractérisation

- CBNG compte 132 fichiers de test (`admin/tests`, configuration `admin/phpunit.xml.dist`).
- L'équivalent du moteur de notification de BFNG est l'envoi de courriels de `site/src/Model/EditModel.php` (l. 2516 et 2549, `sendMail`) et `admin/src/Model/VerifyModel.php`. Les tests présents qui touchent à ce modèle : `admin/tests/Unit/Model/EditModelStoreInvariantsTest.php` ; je n'ai pas vérifié s'il couvre l'envoi des courriels (non vérifié).
- Règle utile à retenir de BFNG : n'écrire un test de caractérisation qu'**avant** le refactor visé. Aucun refactor de ce type n'est décidé pour CBNG : il faut d'abord choisir la cible (par exemple l'envoi de courriels de `EditModel`).

### Questions pour Gilles

1. Un refactor de `EditModel` (courriels, stockage) est-il prévu ? Si oui, on écrit d'abord les tests de caractérisation de cet envoi ; sinon on ne porte rien.
2. Confirmer l'abandon du lecteur XML commun pour CBNG (aucun import XML hérité).

---

## Étapes livrables proposées (ordre)

1. **A1** — écran Utilisateur dans la barre native. Indépendant, petit, aucune traduction.
2. **B1** — garde `format=html`, test, règle `AGENTS.md` (si on garde le récapitulatif actuel).
3. **A2** — « Enregistrer et fermer » dans la modale Options de l'élément (seule étape avec traductions : 3 fichiers).
4. **B2** — récapitulatif structuré (seulement si la question B1 de Gilles le demande ; plus gros).
5. Tests de caractérisation : seulement avec un refactor ciblé.

Chaque étape : test manuel dans Joomla requis (le Joomla local n'est pas déployé, donc aujourd'hui seul le CI GitHub exécute la suite) ; en RC, un seul contrôle local ciblé selon `AGENTS.md`.

## Ce qui n'a pas été vérifié

- Aucun écran n'a été ouvert dans Joomla (pas d'instance locale).
- La perte réelle du récapitulatif lors d'une mise à jour groupée avec CBNG.
- Le comportement de `script.php` en ligne de commande/JSON.
- Le suivi des modifications (grisage des boutons) de l'éditeur de vue.
