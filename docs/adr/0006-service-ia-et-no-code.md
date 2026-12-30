# ADR-0006 : Service d'IA, budget et plateforme no code

- Date : 29 décembre 2026
- Statut : accepté (validé par Alexandre le 29 décembre)
- Auteur : Aatish (rédigé avec Claude, IA)
- Ticket : SKO-12

## Contexte

Deux briques du sujet dépendent d'outils extérieurs :

- **la brique IA** (SKO-15, SKO-34) : générer des cartes blanches et noires à la demande, dans le ton choisi (classique ou hard), puis les faire passer par la modération ;
- **la brique no code** (SKO-36, SKO-38) : des automatisations déclenchées par les webhooks signés de l'API (signalement d'une carte, fin de partie…) et un petit outil de modération.

Contraintes : un budget d'étudiant (idéalement proche de zéro), aucune clé secrète dans le dépôt, une démonstration qui doit marcher même sans réseau ou si le service tombe, et un projet qui tourne entièrement avec `docker compose up`.

## Options étudiées

### Service d'IA

| Option | Avantages | Inconvénients |
|---|---|---|
| **Claude Haiku 5.5 (API Anthropic)** | Très bon en français et pour suivre un format imposé (JSON, nombre de trous) ; environ 0,10 $ par million de jetons en entrée et 0,50 $ en sortie ; plafond de dépense réglable dans la console | Compte et clé d'API nécessaires ; dépend du réseau |
| Un autre grand modèle par API (OpenAI, Mistral…) | Qualité comparable, tarifs du même ordre | Aucun avantage décisif pour notre usage ; même dépendance au réseau |
| Un modèle local (Ollama dans Docker) | Gratuit, pas de clé, fonctionne hors ligne | Image de plusieurs Go, lent sans carte graphique, qualité du français et de l'humour nettement plus faible |

### Plateforme no code

| Option | Avantages | Inconvénients |
|---|---|---|
| **n8n auto-hébergé (édition Community)** | Gratuit, sans limite d'exécutions ; tourne dans notre Docker Compose à côté de l'API, donc les webhooks restent en local ; workflows exportables en JSON et versionnés dans le dépôt | Une image de plus à lancer ; mises à jour à notre charge |
| Make (en ligne) | Interface simple | Offre gratuite limitée en opérations ; l'API doit être joignable depuis Internet pour recevoir les webhooks ; workflows hors du dépôt |
| n8n Cloud | Rien à installer | Payant après l'essai ; mêmes soucis de joignabilité que Make |

## Décision

1. **Service d'IA : Claude Haiku 5.5** par l'API Anthropic, appelé uniquement côté serveur (jamais depuis le navigateur).
2. **Budget : plafond de 5 €** configuré dans la console, avec une limite de dépense. Une génération de 20 cartes représente environ 500 jetons en entrée et 1 000 en sortie, soit moins d'un millième de dollar : le plafond couvre largement le développement et la soutenance.
3. **Clé d'API** dans `.env` (variable `IA_API_KEY`), absente de `.env.example` et du dépôt.
4. **Solution de secours** : si l'appel échoue (réseau, plafond atteint, délai dépassé), la partie utilise les cartes en base (seed `001_cartes_secours.sql`, plus de 500 cartes classiques et hard). La démonstration ne dépend jamais de l'IA.
5. **No code : n8n auto-hébergé** (édition Community) dans le Docker Compose, branché sur les webhooks signés en HMAC décrits dans `docs/contrat-webhooks.md` (SKO-36).

## Conséquences

- Les cartes générées passent par la même modération que les autres (signalement, masquage) : l'IA peut produire une carte de mauvais goût, c'est prévu.
- La génération est asynchrone ou limitée en nombre, pour ne pas ralentir le lancement d'une partie.
- Chaque appel à l'IA est journalisé (nombre de cartes, durée, succès ou repli), ce qui sert aussi au journal d'IA et à l'analyse des risques (risque T5 : service d'IA indisponible).
- Si le budget ou la politique de l'école change, le service d'IA est derrière une seule classe : on peut le remplacer sans toucher au reste.
