<div align="center">
<h1>Turtle — Portail de Gestion Locative</h1>
</div>
<p align="center">
<br>
<picture><img src="https://repository-images.githubusercontent.com/1275477979/f74f5103-328f-47ca-8a45-ef8eb8f2c23c" width="600"></picture>
</p>

Une application web pour gérer les propriétés locatives, les locataires, les baux, les tickets de maintenance, les paiements de loyer et les demandes de location. Conçue pour Docker et comme application Home Assistant.

## Démarrage Rapide

### Docker

Exécutez cette commande depuis le répertoire où vous souhaitez créer un répertoire `Turtle/`.

```bash
curl -fsSL https://raw.githubusercontent.com/jessica12ryan/Turtle/refs/heads/stable/install.sh | bash
```

Ensuite, ouvrez `http://localhost` dans votre navigateur (macOS : `open http://localhost`, Linux : `xdg-open http://localhost`).

Au premier démarrage, un assistant de configuration s'affiche. Choisissez **Nouvelle installation** pour configurer les informations du site et créer votre compte administrateur, ou **Restaurer une sauvegarde** pour téléverser un fichier de sauvegarde `.turtle`.

### Module complémentaire Home Assistant

Turtle est disponible comme module complémentaire Home Assistant en deux variantes :

| Module | Canal | Source |
|--------|-------|--------|
| **Turtle** | Stable | `turtle-ha/` |
| **Turtle (Dev)** | Développement | `turtle-ha-dev/` (construit à partir de `master`) |

Les deux prennent en charge l'**ingress** (intégré dans l'interface HA) et l'**accès direct** via le port.

## Fonctionnalités

- **Propriétés** — gérer les détails, photos, type de chauffage, dépôts de garantie, statut d'affichage
- **Locataires** — locataires principal/secondaire, dates de bail, départ planifié, archivage automatique
- **Baux et documents** — téléversement avec auto-titrage, types de documents, courriel avec pièces jointes
- **Tickets de maintenance** — créer, assigner, commenter, suivi des statuts, pièces jointes, archivage/restauration avec résolution des conflits
- **Tableau de bord des loyers** — suivi des paiements par propriété et période de paiement définie (jour d’échéance jusqu’à la veille de l’échéance suivante), indicateurs de statut (payé/partiel/impayé/exonéré/vacant) et exonérations de périodes réservées aux administrateurs et aux propriétaires. Les propriétés vacantes ne sont pas listées et n’attendent aucun paiement ; leur historique reste attaché à la propriété, même après la suppression d’un locataire. L’historique payé ou impayé des anciens locataires est conservé, et les administrateurs et propriétaires peuvent exonérer n’importe quelle période (y compris passée ou vacante) pour indiquer qu’aucun paiement n’est attendu.
- **Demandes de location** — formulaire de soumission public, flux de révision, conversion en locataire. La liste de conversion propose les propriétés vacantes dans votre périmètre, qu’elles soient actuellement affichées ou non.
- **Assistant IA** — requêtes en langage naturel sur les propriétés, les locataires et les tickets. Activé par l’administrateur pour l’installation ; les locataires n’y ont jamais accès. Choisissez un fournisseur dans Paramètres → Assistant IA : OpenAI, Claude (Anthropic), Gemini (Google), OpenRouter, OpenCode (passerelle Zen) ou OpenCode Server (HttpApi auto-hébergé, par ex. `http://192.168.2.4:4096`, authentifié par HTTP Basic avec le nom d’utilisateur `opencode` et le mot de passe configuré ; une tentative de repli avec un nom d’utilisateur vide est effectuée en cas de 401). Chaque fournisseur conserve sa propre clé API, et la liste des modèles peut être actualisée depuis le fournisseur avant l’enregistrement. Les identifiants de propriétés et de locataires sont pseudonymisés avant toute sortie de données de l’installation ; les réponses peuvent être inexactes.
- **Calendrier** — dates d'emménagement, de fin de bail et de départ planifié
- **Ressources** — page de liens partagés, catégories générales et réservées au personnel
- **Sauvegarde et restauration** — sauvegarde complète du système (format `.turtle`) via les paramètres admin
- **Messagerie** — panneau latéral avec utilisateurs en ligne et leur rôle principal, messages directs, badges de non-lus, alertes sonores, limitation de débit, activation par l’administrateur et historique des conversations consultable dans les paramètres
- **Annonces publiques et discussions visiteurs** — les visiteurs anonymes voient les propriétés affichées avec une description publicitaire par propriété et peuvent démarrer une conversation privée bidirectionnelle avec l’équipe de la propriété ; le personnel répond depuis la boîte de réception des discussions visiteurs
- **Profil** — informations personnelles, préférences et photo de profil
- **Courriel** — client SMTP léger, préférences de notification par courriel et dans l’application selon le rôle
- **Contrôle d'accès** — Administrateur, Propriétaire, Gestionnaire immobilier, Maintenance, Locataire

## Autorisations

Le contrôle d'accès utilise un middleware de routage et des autorisations granulaires configurables dans **Paramètres → Autorisations**.

| Rôle | Portée |
|------|--------|
| **Administrateur** | Accès illimité |
| **Propriétaire** | Gestion complète des propriétés, locataires, personnel, baux, tickets, loyers |
| **Gestionnaire immobilier** | Propriétés assignées, locataires, tickets, loyers |
| **Maintenance** | Tickets (voir, mettre à jour le statut, commenter) |
| **Locataire** | Ses propres tickets, baux assignés, statut du loyer, ressources |

### Annonces publiques et discussions visiteurs

Les visiteurs non connectés voient les annonces publiques des propriétés à `/` au lieu du formulaire de connexion ; un lien **Connexion** est affiché dans l’en-tête de la page. Seules les propriétés marquées comme affichées (et non archivées) apparaissent, avec leur photo principale et la description publicitaire rédigée par le gestionnaire. Modifiez la description dans la page d’édition de la propriété ; les espaces réservés `{{name}}`, `{{address}}`, `{{city}}`, `{{province}}`, `{{rent}}`, `{{heating}}` et `{{deposit}}` sont remplacés lors de l’affichage de la carte. Les descriptions longues sont limitées à trois lignes avec un lien **Voir plus** qui affiche le texte complet et, pour les propriétés avec plus d’une photo, une galerie de miniatures. Ces propriétés affichent également un badge **Voir les N photos** sur la photo principale ; le badge ou une miniature ouvre une visionneuse avec navigation précédent/suivant. Chaque URL de photo est toujours autorisée côté serveur uniquement pour les propriétés affichées.

Un visiteur peut envoyer un message à l’équipe de la propriété depuis n’importe quelle carte. Cela démarre une conversation privée bidirectionnelle : le navigateur reçoit un cookie de longue durée et une URL partageable, tandis que l’application ne stocke qu’un hachage SHA-256 du jeton d’accès. Seul le détenteur de cette URL peut lire la conversation. Les visiteurs sont identifiés par l’adresse courriel utilisée et ont **une conversation par propriété** — écrire à nouveau à la même propriété ajoute des messages au même fil. Le visiteur reçoit par courriel le lien privé lors de son premier message, ainsi qu’un lien « hub » unique vers `/listings/conversations/{token}` qui liste toutes ses conversations de propriétés ; le lien hub fonctionne aussi après l’effacement des données du navigateur. Le panneau « Reprendre une conversation » sur `/listings` affiche les discussions enregistrées dans le navigateur actuel et peut envoyer par courriel un nouveau lien hub à l’adresse utilisée. L’émission d’un nouveau lien n’invalide jamais les liens précédents, et seuls les hachages de tous les jetons émis sont stockés. Les membres du personnel disposant de l’autorisation `guest_chats.access` (propriétaires, gestionnaires immobiliers et administrateurs par défaut) lisent et répondent depuis **Discussions visiteurs** ; les réponses sont limitées aux propriétés gérées par le membre du personnel. Chaque nouveau message de visiteur crée une notification dans l’application et un courriel pour le gestionnaire immobilier assigné uniquement — ou pour le propriétaire si la propriété n’a pas de gestionnaire ; les administrateurs ne sont pas notifiés. Chaque réponse du personnel envoie au visiteur un courriel avec un nouveau lien direct vers la conversation.

## Courriel

Configuré via **Paramètres → Général** (SMTP) et **Paramètres → Notifications** (préférences par rôle).

- **Docker dev** : Mailpit intégré à `mailpit:1025`, interface à `localhost:8025`
- **Module HA** : Mailpit intégré dans le conteneur, port configurable
- **SMTP personnalisé** : Défini dans l'interface des paramètres ou le fichier `.env`

### Gmail OAuth2 (XOAUTH2)

1. Dans Google Cloud Console, créez un **ID client OAuth** (application Web) avec la portée Gmail API `https://mail.google.com/`.
2. Copiez l’**URI de redirection** exacte affichée dans **Paramètres → Général → Courriel (SMTP)** dans les *URI de redirection autorisés* du client.
3. Enregistrez l’ID client et le secret client dans Turtle, choisissez **OAuth2 (Google)** comme méthode d’authentification, puis cliquez sur **Se connecter avec Google**.
4. Définissez l’hôte SMTP sur `smtp.gmail.com`, le port sur `587` (STARTTLS) ou `465` (TLS implicite), et laissez le mot de passe vide.

Vous pouvez aussi coller un jeton d’actualisation généré en dehors de Turtle dans le champ **Jeton d’actualisation**. Les jetons sont stockés dans la table des paramètres, ils persistent donc dans Docker et dans le module complémentaire HA. Le module accepte aussi les options `mail_auth_mode`, `mail_oauth_client_id`, `mail_oauth_client_secret`, `mail_oauth_refresh_token` et `mail_oauth_email`.

## Localisation

- Langues : anglais, français, espagnol — configurables dans Paramètres ou par utilisateur
- Fuseau horaire : valeur globale par défaut + remplacement par utilisateur
- Pays : Canada ou États-Unis (provinces/états, formats postaux/code postal)
- Synchronisation NTP : serveur configurable, mise en cache horaire, alerte de dérive sur le tableau de bord

## Mise à Jour

**Docker** (admin) : Paramètres → Mises à jour → Appliquer la mise à jour. Le tableau de bord admin vérifie automatiquement les mises à jour disponibles au plus toutes les six heures ; Paramètres → Mises à jour → Vérifier les mises à jour lance une vérification immédiate.

**Module HA** : Reconstruire le module ou utiliser le programme de mise à jour dans le conteneur.

## Données Persistantes

- Base de données MySQL → volume Docker `mysql-data`
- Fichiers téléversés (baux, photos, tickets) → volume Docker `turtle-storage`
- Les journaux d’erreurs MySQL/MariaDB ne sont lisibles que par le groupe web (`0640`) ; la page Paramètres → Journaux utilise cet accès de groupe, donc aucun fichier journal lisible par tous n’est nécessaire.

## Licence

Double licence : **AGPL-3.0** (`LICENSE-AGPL.md`) pour l’application hébergée (utilisation réseau) et **MIT** (`LICENSE-MIT.md`) pour le code de bibliothèque réutilisable. Voir `LICENSE-AGPL.md` pour les conditions AGPL et `LICENSE-MIT.md` pour les conditions MIT.

Mainteneur : jessica12ryan — jessica12ryan@outlook.com

## Contribution

Consultez [CONTRIBUTING.md](CONTRIBUTING.md) pour la configuration de développement, les normes de codage et les directives pour les demandes de tirage.

## Versions

- **`stable`** — Versions publiées pour la production
- **`master`** — Branche de développement active
