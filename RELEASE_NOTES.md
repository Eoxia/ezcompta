# [EzCompta] [23.0.1] - Correctif : journal de Dolibarr rempli d'avertissements

Description : version corrective. Le module n'écrit plus d'avertissements dans le journal de Dolibarr à chaque page affichée. Aucune fonction n'est ajoutée ni modifiée.

**Le module demande Dolibarr 23 au minimum et 24 au maximum.**

## Améliorations & corrections

### Journal de Dolibarr

* Le module annonçait à Dolibarr un fichier qui n'existe pas (`class/actions_ezcompta.class.php`). Dolibarr le cherchait plusieurs fois par page et écrivait à chaque fois un avertissement, jusqu'à environ 12 Mo de journal par jour sur une instance en production. Le module ne l'annonce plus.

## Mise à jour

**Désactivez puis réactivez le module** après avoir remplacé les fichiers : c'est la réactivation qui supprime l'ancien réglage. Aucune donnée n'est modifiée.

## Comparaison des versions [23.0.0](https://github.com/Eoxia/ezcompta/compare/23.0.0...23.0.1) et 23.0.1

* [#41] [Mod] fix: aucun hook déclaré, le module n'a pas de classe d'actions [`a048382d`](https://github.com/Eoxia/ezcompta/commit/a048382d)
* [#31] [CI] feat: PHPStan, lint PHP et parité des langues [`3138210c`](https://github.com/Eoxia/ezcompta/commit/3138210c)
* [#28] [Mod] fix: exclure l'outillage du dépôt de l'archive de release [`f1faa39f`](https://github.com/Eoxia/ezcompta/commit/f1faa39f)
