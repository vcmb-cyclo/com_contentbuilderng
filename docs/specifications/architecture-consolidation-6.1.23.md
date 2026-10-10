# ContentBuilder NG 6.1.23 — référence de consolidation

Analyse du 1er octobre 2026, validée par Gilles avant le lancement de RC1.
Base examinée : `gil_6.1.23`, commit `01b23e3f`, code distribué 6.1.22.
Ce document DEV n'est pas distribué dans l'extension.

## Décision validée

Consolider progressivement le produit en six RC, sans réécriture générale.
Séparer la logique métier CB des adaptateurs aux événements Joomla. Conserver
la chaîne actuelle de distribution : aucun nouveau package `pkg_*` pour 6.1.23.
EN/FR/DE restent incluses. PHP 8.3 est le minimum, PHP 8.4 la cible principale ;
PHP 8.5 reste expérimental jusqu'à validation réelle sous Joomla.

La cible est neuf plugins livrés ; elle reste à onze si les contrats Storage
ne permettent pas encore l'intégration de Trash/Untrash. Le nombre de plugins
n'est pas un objectif indépendant de leur responsabilité.

## Diagnostic et responsabilité des 17 plugins

| Plugin | Fonction et cible |
| --- | --- |
| CBStats | Conserver l'adaptateur optionnel de balises, présentations et assets. Le moteur `StatsService` est partagé avec l'API du composant. |
| CBList | Conserver l'intégration optionnelle des List Views dans les articles ; les menus et listes CB restent natifs. |
| Permission Observer | Conserver le pont de sécurité des articles Joomla associés à CB ; déléguer les décisions à CB. |
| System | Conserver les événements Joomla ; déplacer progressivement synchronisation, publication et groupes vers les services CB. |
| Download | Conserver l'adaptateur de contenu ; accès, téléchargement et comptage appartiennent aux services CB. |
| Image Scale | Conserver l'adaptateur ; transformation et cache appartiennent au service image CB. |
| Rating | Conserver l'adaptateur ; centraliser permissions et rendu dans CB. |
| Content Verify | Conserver l'adaptateur de balises ; orchestration dans le service de vérification CB. |
| PayPal | Conserver le fournisseur externe optionnel ; sécuriser le transport et valider le paiement réel. |
| Passthrough | Intégrer comme stratégie native de vérification sans paiement ; ce n'est pas un exemple vide. |
| Trash | Intégrer au service d'actions de liste, avec délégation des effets Joomla à `ArticleService`, sous réserve du contrat Storage. |
| Untrash | Même cible que Trash ; préserver l'identité complète de la source. |
| Submit Sample | Retirer du package standard ; conserver un exemple développeur et les événements publics. |
| Thoth | Preset interne standard ; préserver CSS et génération des modèles. |
| Dark | Variante interne ; dépend actuellement des CSS de Thoth. |
| Khepri | Preset interne ; préserver le rendu existant. |
| Blank | Preset minimal interne et base développeur. |

Ne pas fusionner les quatre adaptateurs Download/Image Scale/Rating/Verify :
leur désactivation individuelle reste utile. Désactiver CBStats arrête les
balises, mais pas les calculs appelés directement par l'API. Un arrêt global
du moteur statistique serait une décision fonctionnelle séparée.

## Constats de l'analyse

- L'installation réactive tous les plugins livrés, même volontairement désactivés.
- Le nettoyage des thèmes supprime les éléments hors liste et réaffecte leurs
  vues à Thoth, y compris les thèmes tiers.
- Les réponses retournées par PayPal/Passthrough ne sont pas ajoutées au
  résultat des événements modernes. Une sonde isolée du dispatcher Joomla
  a confirmé que les retours d'un subscriber ne sont pas collectés.
- Image Scale installe un gestionnaire d'erreurs global vide.
- PayPal désactive la vérification TLS et contient un fallback historique
  `fsockopen` incohérent avec l'URL HTTPS.
- Untrash joint les records par `record_id` sans `type`/`reference_id`.
- Le rendu des wrappers efface des listeners du dispatcher global.
- Trash supprime directement dans `#__content` après création d'article.
- Permission Observer laisse passer une source indisponible ; l'exposition
  effective dépend aussi des ACL Joomla de l'article.
- Les 17 providers utilisent le constructeur de plugin avec dispatcher,
  déjà deprecated en Joomla 6 et annoncé supprimé en Joomla 7. Cinq plugins
  déclarent les propriétés historiques `$app`/`$db`.
- PHP 8.5 déprécie deux `curl_close()` PayPal et neuf `imagedestroy()` Image Scale.
  Les `finfo_close()` trouvés dans Download sont commentés.
- Autres dettes déjà inventoriées : namespaces de session, ancien script
  d'installation, usages MVC et `Form::getInstance`.

Ces constats ne constituent pas une recette complète : aucun paiement,
upgrade, traitement d'image ou changement d'état en base n'a été exécuté
pendant l'analyse initiale. Ne pas extrapoler une compatibilité Joomla 7.

## Frontières Storage et extensions tierces

Le Storage gère les données sources et leurs capacités. Les services records
gèrent identité et métadonnées ; les actions orchestrent les transitions ;
`ArticleService` gère les effets sur Joomla ; les services de rendu gèrent
HTML et ressources ; les plugins reçoivent les événements externes.

Avant d'intégrer les actions et de restructurer la synchronisation, valider
`(type, reference_id, record_id)`, les sources en lecture seule, le partage
d'un record entre plusieurs vues et les effets autorisés sur leurs articles.
Ne pas placer les paiements, actions de liste ou images dans les Storages.

Conserver les contrats publics utiles aux extensions tierces. L'import d'un
plugin nommé ne garantit pas qu'il est le seul listener déjà enregistré.
Les fournisseurs/actions doivent être sélectionnés explicitement.
Les modèles enregistrés ne doivent jamais être régénérés pendant un update.

## Langues et migrations

Inventaire initial : 96 INI (32 par langue), parité/syntaxe et absence de
doublons internes vérifiées. 622 clés répétées entre fichiers par langue ;
43 valeurs divergentes EN, 76 FR, 41 DE. Les 496 clés sans référence littérale
complète sont des candidates, pas des suppressions validées : pluriels,
construction dynamique et usages externes doivent être vérifiés.

Les textes des fonctions intégrées rejoignent le composant ; les textes des
plugins conservés restent dans leurs extensions. Préserver les séparations
site/admin/métadonnées nécessaires et les overrides Joomla. Corriger les
divergences éditoriales et les messages anglais codés en dur en RC6.

Aucun plugin livré ne déclare de SQL propre : les tables restent au composant
et ne doivent pas disparaître avec un plugin intégré. Une migration doit
identifier les éléments concernés, préserver activation/paramètres, vérifier
le transfert et retirer seulement les éléments connus appartenant au produit.
Ne pas supprimer aveuglément une copie personnalisée.

Distinguer services/adaptateurs pérennes et migrations historiques ciblées,
idempotentes. Leur retrait dépend des versions d'origine encore supportées.

## Plan des six RC

| RC | Périmètre | Validation |
| --- | --- | --- |
| RC1 | Installation prévisible, activations/paramètres préservés, protection des tiers, nettoyage borné, erreurs importantes explicites. | Installation propre, update 6.1.22, réinstallation répétée, plugins désactivés, thèmes tiers, langues tierces, données et idempotence. |
| RC2 | Providers et événements modernes, résultats/sélection des listeners, erreurs locales, PHP 8.5 et transport PayPal. | Dispatcher réel, refus/succès de vérification, plusieurs actions/fournisseurs/wrappers, aucun résultat perdu ou listener tiers effacé. |
| RC3 | Passthrough natif, exemple hors package, actions si Storage prêt, extraction métier système ciblée. | Deux sources avec IDs communs, plusieurs vues, lecture seule, publication/restauration, extension tierce ; aucun effet doublé. |
| RC4 | Quatre presets internes, assets/génération, extension de thème tiers préservée. | Liste/détail/édition/menus/articles, dark mode et modèles personnalisés ; aucun modèle écrasé. |
| RC5 | Services de ressources/rendu derrière les adaptateurs individuels. | Fichiers protégés, uploads/images/cache/votes/vérification et désactivations ; ACL et absence d'effets externes. |
| RC6 | Propriété/cohérence des traductions, nettoyage final, packaging et recette cumulative. | EN/FR/DE partout, update direct 6.1.22 et chaque RC, package officiel validé, Joomla 6.1/6.2 et PHP 8.3/8.4/8.5. |

RC cumulatives : RC3 dépend des contrats RC2 ; RC4/RC5 utilisent l'installation
RC1 ; RC6 vérifie la convergence. Restaurer fichiers ET base depuis un snapshot
si une migration a déplacé des paramètres ou retiré une extension.

## RC1 — décisions d'implémentation

Implémentation locale du 1er octobre 2026 sur `gil_6.1.23`, à partir de
`01b23e3f` (6.1.22). La distribution reste composée des mêmes 17 plugins.
Les manifestes restent en 6.1.22 pendant cette recette : aucune promotion
6.1.23-RC1 ni modification de version de plugin n'a été faite.

### Politique d'installation et de mise à jour

- Installation neuve : les 17 plugins distribués sont activés, conformément
  à la politique existante. Un plugin manquant réinstallé est traité comme
  nouveau ; un plugin présent désactivé reste désactivé.
- Avant toute installation imbriquée ou désactivation historique, mémoriser
  `enabled`, `params`, `access` et `ordering`. Restaurer ces valeurs après
  installation ; la capture n'est pas remplacée pendant le même parcours.
- Une identité historique connue peut fournir la configuration d'un plugin
  canonique absent. Un plugin canonique déjà présent conserve la priorité.
- Refuser des doublons d'une même identité ayant des configurations
  contradictoires avant de modifier l'installation. La déduplication ne
  concerne désormais que les identités exactes des plugins distribués ; les
  extensions tierces et leurs variantes ne sont pas fusionnées.
- L'ancien `contentbuilderng_stats` est désactivé sans désinstallation ni
  suppression de fichiers. Ses paramètres restent disponibles. Il ne peut
  plus écraser une configuration CBStats canonique préexistante.

### Protections des fichiers, thèmes et langues

- Vérifier en preflight les 17 identités de manifests, leurs fichiers/dossiers
  déclarés et les dossiers de langues du composant. Un package incomplet
  échoue explicitement, sans se rabattre sur les anciens plugins installés.
- Supprimer les purges de langues fondées sur un préfixe, le nettoyage
  générique des dossiers de plugins historiques et l'effacement des anciens
  dossiers de composant/media susceptibles de contenir des personnalisations
  ou uploads. Le nettoyage des fichiers de runtime explicitement obsolètes et
  des plugins de validation/Ping déjà retirés reste celui de la 6.1.22.
- Copier les langues du composant par fusion, sans effacer le dossier cible.
  Conserver aussi les anciens dossiers `languages/`. Les traductions tierces
  globales, locales et les fichiers supplémentaires des plugins restent présents.
- Ne plus désinstaller de thèmes historiques. Seules les références de vue
  `joomla3` et `joomla6` migrent vers `thoth`. Toutes les autres références,
  notamment un thème tiers, restent inchangées.
- Les erreurs d'installation de plugins ou de copie des langues remontent au
  parcours Joomla au lieu de poursuivre silencieusement.

La vérification du code a précisé le diagnostic : la suppression du dossier
de langues cible constituait un risque supplémentaire, distinct des purges
globales. Le script possédait déjà un mécanisme de signalement des erreurs
critiques ; RC1 le conserve et rend les échecs concernés explicites.

### Recette exécutée

Sites et bases Docker neufs, exclusivement dédiés à RC1 ; production intacte.
MariaDB `11.8.6-MariaDB-ubu2404` dans les trois cas.

| Environnement | Installation propre | Conservation après update/réinstallation |
| --- | --- | --- |
| Joomla 6.1.4 / PHP 8.4.25 | Installation de la stable 6.1.22 | Mise à jour depuis 6.1.22, puis réinstallations RC1 : OK |
| Joomla 6.2.0-rc1 / PHP 8.4.25 | RC1 : OK, 17 plugins activés | Réinstallations RC1 avec personnalisations : OK |
| Joomla 6.1.4 / PHP 8.3.32 | RC1 : OK, 17 plugins activés | Réinstallations RC1 avec personnalisations : OK |

Chaque comparaison contrôle 14 tables de données, six enregistrements Storage,
21 configurations de plugins (17 distribués, trois tiers et ancien Stats),
15 fichiers personnalisés, l'état désactivé de quatre plugins et leurs
paramètres/accès/ordre, un thème tiers et un alias historique `joomla6`.
La répétition conserve ces résultats. La migration historique d'ordre Storage
`0 → 1`, déjà présente en 6.1.22, est prise en compte explicitement ; aucune
perte d'enregistrement ou de configuration n'a été observée.

Un ZIP dérivé volontairement privé du provider PayPal est refusé en preflight
avec le chemin du fichier manquant. Une nouvelle comparaison confirme que
les données et fichiers personnalisés restent intacts après cet échec.

- Tests unitaires comportementaux : installation neuve, état désactivé,
  paramètres/accès/ordre, capture immuable, tiers exclus, historique Stats,
  priorité canonique, identités historiques, doublons contradictoires,
  package incomplet et répétition de la restauration.
- Tests ciblés PHP 8.3 : **12 tests, 98 assertions, OK**, en incluant le test
  existant de l'ordre des informations d'environnement.
- Suite complète PHP 8.4 : **1 027 tests, 5 811 assertions, OK**, dans une copie
  temporaire Linux en LF. La lecture directe du checkout Windows a révélé
  un test existant sensible aux CRLF (`StorageRegressionFixesTest`) ; aucun
  fichier Storage n'a été modifié pour contourner ce problème.
- Propriété et écriture vérifiées comme `www-data` sur **1 793 fichiers et
  dossiers** ContentBuilder NG dans chacun des trois sites.
- Syntaxe des trois fichiers de production modifiés : OK sous PHP 8.5.
  Aucun test fonctionnel PHP 8.5 n'est revendiqué.
- ZIP de test construit par `scripts/build-package.sh`, puis validé par
  `scripts/validate-package.sh` : **environ 4,6 Mo**, inférieur à
  10 Mo et sans dépendances de développement. Taille exacte disponible dans
  l'artefact local ; aucun SHA de ZIP de test généré.
- Aucun warning, deprecated, exception ou erreur pertinent dans les logs des
  trois dernières installations réussies ; l'erreur du package volontairement
  incomplet constitue le résultat attendu du test négatif.

Les scripts et preuves de recette locale sont conservés dans
`qa-artifacts/rc1-installation/` (hors distribution). Le ZIP technique est
dans `build/rc1-installation-test/`, distinct du ZIP stable et d'une RC finale.

### Limites et suite

La conservation ne signifie pas qu'un fichier de runtime distribué et modifié
à la main résiste à une mise à jour Joomla : les fichiers fournis restent
remplacés normalement. Les fichiers supplémentaires, thèmes tiers, uploads,
traductions personnalisées et configurations couverts par la recette sont
préservés. Les anciennes traductions et copies historiques conservées pourront
nécessiter un nettoyage dont la propriété sera établie pendant RC6.

L'installation n'est pas rendue transactionnelle sur l'ensemble fichiers/base.
Les migrations historiques nécessaires à l'installation SQL restent en
preflight, après les contrôles du package. Une erreur ultérieure peut encore
nécessiter une restauration fichiers **et** base ; RC1 ne promet pas un rollback
automatique complet.

Les défauts d'événements/providers, transport PayPal, erreurs ImageScale et
compatibilité fonctionnelle PHP 8.5 restent au périmètre RC2. Aucun travail
RC2–RC6 n'a été effectué. La compatibilité globale de tous les parcours métier
n'est pas déduite de cette recette d'installation.

RC1 est prête pour validation de Gilles avant génération d'une
`6.1.23-RC1` finale. Aucun commit, push, PR, release ni publication effectué.


## Paquet local RC1 — 3 octobre 2026

La RC1 distribuable porte la version `6.1.23-RC01` sur `gil_6.1.23`.
Elle conserve l'implémentation d'installation déjà développée et reprend tous
les correctifs publiés de 6.1.22.1 : outils List View indépendants des panneaux
Edit, héritage du préfixe en Détail, nettoyage du marqueur SQL redondant et tests.
L'exception CI braces autorisée est également reprise.

Les 17 plugins restent en 6.1.22.1, dernière version stable publiée : leurs
fichiers de runtime ne sont pas modifiés pour cette RC. EN/FR/DE restent incluses.
Le flux Joomla Update reste celui de la stable 6.1.22.1.

Le paquet est généré par le builder de production et contrôlé par le validateur
de contenu. Aucune installation, commit, push, PR ou release n'est demandé pour
cette préparation. La recette antérieure ci-dessus n'est pas une installation
de cette nouvelle archive ; les parcours RC2–RC6 ne sont pas inclus.

Contrôle ciblé de cette préparation : PHP 8.4.25, 62 tests et 1 024 assertions
réussis (installation/plugins, menus, limites, titre et versions). Aucune recette
fonctionnelle Joomla ni installation de ce paquet n'est effectuée ici.
