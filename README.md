# archeologie

Plugin CollectiveAccess Providence pour les structures où **arrivent** les collections
archéologiques : services régionaux, dépôts, musées de site.

Première version : le **volume total des contenants de chaque opération**. Les fonctions communes
(contenants, taux d'occupation des réserves) sont dans les plugins `contenants` et `occupation` du
dépôt `providencePlugins`.

Licence : GNU GPL version 3 (fichier `LICENSE`).

## Ce que fait le plugin

- **Volume de l'opération**, dans la colonne de gauche de sa fiche : mètres cubes, nombre de
  contenants, contenants sans mesure, date du calcul.
- **Outils > Opérations archéologiques** : la liste des opérations avec commune, année, volume,
  contenants et total ; bouton « Nouvelle opération ».
- **Contenants sans mesure** d'une opération.

Avec le plugin `entrees` (providencePlugins), l'opération porte un bloc répétable « Versement », une
ligne par arrivage, saisie sur quatre lignes : numéro, versé par, emplacement visé ; date prévue,
date de réception, document ; quantité annoncée, unité, nombre de contenants ; note. La colonne de gauche compare alors le total annoncé
des versements reçus aux contenants de l'opération. Avec le plugin `occupation`, la « Date de sortie
prévue » de l'opération retire ses contenants de la prévision à partir de cette date
(clé `planned_exits` de `occupation.conf`).

Le volume additionne les mesures des contenants rattachés à l'opération, avec les règles du plugin
`occupation` : un contenant qui a hauteur, largeur et profondeur compte pour lui-même et ce qu'il
contient est ignoré ; un contenant sans hauteur (palette) compte pour les contenants placés
directement dedans ; un contenant sans mesure et sans contenant à l'intérieur est signalé à part.
Seuls les contenants sont mesurés : un lot de mobilier sans contenant ne pèse rien.

Le calcul se fait en tâche de fond, dans une table du plugin. La fiche de l'opération n'est jamais
enregistrée par le calcul. Un contenant rattaché, mesuré ou emboîté met le volume à jour en
quelques secondes ; une suppression est rattrapée au passage suivant de la tâche de fond
(`caUtils process-task-queue`), et un passage complet a lieu une fois par jour.

## Ce que le profil doit porter

Le plugin lit ces codes dans sa configuration ; rien n'est désigné par un numéro.

| Élément | Code livré |
|---|---|
| Type de collection « Opération archéologique » | `operation` |
| Relation contenant → opération (`ca_objects_x_collections`) | `part_of` |
| Colonne « Commune » de la liste | les lieux liés à l'opération (`place_column`, `place_relationship`) |
| Champ affiché comme année dans la liste | `archeo_annee` |

Le dossier `parametrage/` décrit le socle posé sur le profil Musées de France v4 :

- `types.json` : le type de collection `operation` et quatre types d'objet (`lot_mobilier`,
  `isolat`, `prelevement`, `archive_fouille`) ;
- `profil.json` : champs de l'opération (type, année, référence de l'opération), relations
  opérateur, responsable et service de tutelle, bloc « Versement » et date de sortie prévue (écran
  « Versements »), champ « US » des objets, et les écrans de saisie ;
- `france.json` : libellés « Numéro OA » et « Opérateur, responsable et SRA » ;
- `wallonie.json` : libellés wallons, et l'écran « Inventaire du dépôt agréé » (catégorie,
  propriétaire, provenance, état de conservation). **La liste des catégories est livrée vide** :
  les cinq intitulés de l'article R.76-1 du Code wallon du Patrimoine restent à saisir.

Ces fichiers sont des spécifications pour l'outil de paramétrage d'idéesculture ; ils servent
aussi de référence pour reporter le socle dans un profil d'installation.

Le socle réutilise ce que le profil porte déjà, sans champ parallèle :

- la commune et le lieu-dit de l'opération sont des **lieux** liés à l'opération (relation
  `location` du profil), pas des champs texte ;
- le service de tutelle est une **entité** liée à l'opération (relation `archeo_tutelle`), comme
  l'opérateur et le responsable ;
- l'écran du mobilier reprend les champs du profil `site_nom`, `site_numero`, `preci_decouverte`,
  `contexte_archeo`, `description`, `dimensions`, `obj_etat_courant` et `note`.

La référence de l'opération est un champ générique : son libellé se règle sur l'écran de saisie de
chaque instance.

## Installation

```bash
ln -s /chemin/vers/archeologie /chemin/vers/providence/app/plugins/archeologie
```

Le plugin `occupation` doit être présent dans `app/plugins/` : il porte les règles de mesure.

Le plugin est **désactivé par défaut** : créer `conf/local/archeologie.conf` (non versionné) avec
`enabled = 1` et les clés qui diffèrent de `conf/archeologie.conf`. Ses trois tables
(`plugin_archeologie_volumes`, `plugin_archeologie_dirty`, `plugin_archeologie_unmeasured`) sont
créées à la première ouverture de l'écran ou au premier passage de la tâche de fond.

## Droits

| Action de rôle | Effet |
|---|---|
| `can_view_archeologie` | liste, ligne de la fiche opération, entrée du menu Outils |
| `can_recompute_archeologie` | bouton « Tout recalculer maintenant » |

Une opération que l'utilisateur ne peut pas lire n'apparaît pas dans la liste.

## Limites connues

- Les versements (une ligne par arrivage) et la prévision d'occupation ne sont pas dans cette
  version.
- Wallonie : seuls les champs existent ; ni export annuel, ni liste des fiches incomplètes.
- Pas de versement sortant, de statut d'opération calculé ni de verrouillage.
- Le menu « Nouveau » d'une instance peut ne pas proposer le type Opération : la création passe
  alors par le bouton de la liste.
- Le message affiché quand le plugin `occupation` est absent n'a pas été essayé à l'écran.

## Compatibilité

Providence 2.0.12, PHP 8.4.
