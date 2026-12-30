-- Seed 001 : le paquet de cartes du jeu (SKO-35). Textes originaux.
-- Données de référence : à charger aussi en production. Le moteur copie ce paquet dans la
-- table carte au lancement de chaque partie ; il servira de secours à l'IA (risque T5).
--
-- AJOUTER UNE CARTE = ajouter une ligne dans la bonne liste. Règles d'écriture :
--   * Carte noire : « ____ » (4 tirets bas) pour chaque trou, 1 à 3 trous.
--     Jamais « de ____ », « à ____ » ni « en ____ » : avec « le facteur », on lirait « de le facteur ».
--     Pas de verbe accordé avec le trou : la carte posée peut être au singulier ou au pluriel.
--   * Carte blanche : un groupe nominal avec son article, sans majuscule ni point final,
--     pour se glisser au milieu de n'importe quelle phrase.
--   * Aucune personne réelle, aucune marque, aucun groupe de personnes pris pour cible.
-- Ces règles sont vérifiées par game/api/tests/CartesTest.php.

-- Le fichier fait foi : on vide puis on recharge. Avec un simple ON CONFLICT DO NOTHING,
-- une carte corrigée ou retirée ici resterait pour toujours dans les bases déjà installées.
-- Sans danger pour les parties : elles ont leur propre copie dans la table carte.
-- Tout le fichier passe dans une seule transaction : personne ne voit la table vide.
DELETE FROM carte_secours;

-- Le texte entre $cartes$ est découpé en lignes : une ligne = une carte. Cette écriture évite
-- de doubler chaque apostrophe. Un doublon exact fait échouer le chargement (index unique).
-- nb_trous est compté dans le texte, pas saisi à la main : il ne peut pas être faux.
INSERT INTO carte_secours (couleur, texte, nb_trous, contenu)
SELECT 'noire', btrim(ligne), regexp_count(ligne, '____'), 'classique'
FROM regexp_split_to_table($cartes$
Mon réveil ne sonne plus : il diffuse ____.
Le wifi est en panne, alors toute la famille redécouvre ____.
J'ai ouvert le frigo à 3 h du matin et j'y ai trouvé ____.
La mairie inaugure enfin une statue qui représente ____.
Mon horoscope est formel : cette semaine, je dois éviter ____.
Le GPS m'a fait traverser un champ pour contourner ____.
Pour mon anniversaire, mes collègues se sont cotisés pour ____.
Le nouveau super-héros a un seul pouvoir : ____.
Dans ma valise, la douane a découvert ____.
Mon thérapeute a posé son stylo quand j'ai mentionné ____.
Pour mon exposé en classe, j'ai choisi ____.
Au vide-grenier, j'ai échangé mon vélo contre ____.
Le chef recommande son plat signature : ____ sur lit de roquette.
Mon voisin a sonné à minuit pour me montrer ____.
Les archéologues ont ouvert le tombeau et découvert ____.
Cet été, la tendance sur les plages, c'est ____.
Un observatoire a reçu un message extraterrestre. Il disait seulement : « ____ ».
Je ne crois pas aux fantômes, mais une nuit, j'ai vu ____.
Mon CV tient en deux mots et ____.
Le musée a dû fermer une salle entière pour protéger ____.
J'ai mis une étoile à cet hôtel : dans la baignoire, il y avait ____.
Le secret d'un couple qui dure, c'est ____.
La météo annonce un week-end avec ____.
À la cantine, le lundi, c'est toujours ____.
Mon chien a enterré ____ dans le jardin du voisin.
Le discours du témoin a dérapé quand il a évoqué ____.
Pour s'endormir, certains comptent les moutons. Moi, je compte sur ____.
L'ascenseur s'est bloqué. À l'intérieur : moi, un inconnu et ____.
La notice est claire : ne jamais mettre au micro-ondes ____.
Au rayon des objets trouvés, personne n'est venu réclamer ____.
Le nouveau sport olympique consiste à lancer ____ le plus loin possible.
Ma liste de courses : du pain, du lait et ____.
La réunion aurait pu être un e-mail. Ou alors ____.
Mon grand-père a tout connu : la guerre, la télé en noir et blanc et ____.
Le plombier a regardé sous l'évier et a murmuré : « ____ ».
Cette année, le Père Noël a été remplacé par ____.
Le prochain film catastrophe s'appellera « ____ ».
J'ai demandé un signe à l'univers. J'ai reçu ____.
Le règlement intérieur interdit désormais ____ dans les couloirs.
Pour séduire, mon oncle ne jure que par ____.
Avant de partir en randonnée, vérifiez que vous avez bien ____.
Mon mot de passe est trop facile à deviner : c'est ____.
Le marié a dit oui, puis il a vu ____.
La cuisine moléculaire a enfin réussi à transformer en mousse ____.
En fouillant l'historique de mon père, j'ai compris ____.
Au bout de trois jours de méditation, j'ai vu ____.
Le train est arrêté en pleine voie en raison d'un incident : on a croisé ____.
Mon permis m'a été refusé parce que j'ai confondu le frein avec ____.
La nouvelle épreuve du bac porte sur ____.
Le karaoké s'est arrêté net quand quelqu'un a apporté ____.
Dans cent ans, les historiens résumeront notre époque par ____.
J'ai adopté un mode de vie sain : zéro sucre, zéro alcool, mais ____.
Le vétérinaire a été clair : mon chat a avalé ____.
L'escape game était facile jusqu'à la dernière salle, qui contenait ____.
Ma machine à laver a rendu mes chaussettes, mais elle a gardé ____.
Le coiffeur m'a proposé une coupe inspirée par ____.
Au loto du village, le gros lot, c'était ____.
Je suis en télétravail. Traduction : moi, un plaid et ____.
Le drone de livraison a laissé tomber ____ dans ma piscine.
On reconnaît un vrai gourmand quand il beurre ____.
La révolution a commencé le jour où on a taxé ____.
Le conteur a fermé son livre et dit : « La morale, les enfants, c'est ____. »
Mon coach de vie m'a conseillé d'enlacer chaque matin ____.
Le syndic a voté à l'unanimité contre ____.
Mon premier tatouage représentera ____.
Dans la boîte à gants, il y a les papiers, une lampe et ____.
Le magicien a claqué des doigts et fait disparaître ____.
Si je gagne au loto, j'achète ____ et je ne réponds plus au téléphone.
Mon imprimante refuse d'imprimer, mais elle accepte ____.
Personne ne m'avait prévenu que devenir adulte, c'était surtout ____.
La sorcière touille son chaudron : une plume, deux crapauds et ____.
Le grand débat de ce soir : pour ou contre ____ ?
Une appli géniale : tu prends en photo ____ et elle t'envoie ____.
Mes parents voulaient un médecin. Ils ont eu ____ et ____.
J'ai mélangé ____ avec ____, et maintenant le quartier est évacué.
La recette est simple : on fouette ____, puis on ajoute délicatement ____.
Dans le duel final, le héros affronte ____ armé seulement avec ____.
Le divorce est prononcé : madame garde ____, monsieur garde ____.
Avant, je collectionnais ____. Depuis la thérapie, je préfère ____.
Ce restaurant est spécial : l'entrée, c'est ____ et l'addition, c'est ____.
Mon rêve était étrange : je poursuivais ____ en criant « ____ ».
On ne choisit pas sa famille. Moi, j'ai eu ____ et ____.
Le scientifique a croisé ____ avec ____. Le comité d'éthique enquête.
La brocante proposait ____ pour deux euros et ____ gratuitement.
Au colocataire qui a mangé ____ : sache que c'était ____.
Le parc d'attractions ouvre deux manèges : « ____ » et « ____ ».
Pour réparer la voiture, le garagiste a remplacé ____ par ____.
Il y a deux types de personnes : celles qui aiment ____ et celles qui cachent ____.
Mon dimanche idéal : ____ le matin, ____ l'après-midi.
Le détective a tout compris en voyant ____ posé sur ____.
Petite annonce : échange ____ en bon état contre ____.
Le tour du monde m'a appris deux choses : respecter ____ et fuir ____.
Mon profil de rencontre dit que j'aime ____. En vrai, j'aime ____.
La fable s'intitule « ____ et ____ ». Personne n'a compris la morale.
La bande-annonce promet ____, le film montre surtout ____.
Mon groupe de musique : ____ au chant, ____ à la batterie et ____ au triangle.
Le menu du jour : ____ en entrée, ____ en plat et ____ en dessert.
Trois choses à emporter sur une île déserte : ____, ____ et ____.
Ma vie en trois tomes : « ____ », « ____ » et « ____ ».
La devise de notre famille : ____, ____ et ____.
$cartes$, '\n') AS ligne
WHERE btrim(ligne) <> '';

INSERT INTO carte_secours (couleur, texte, nb_trous, contenu)
SELECT 'blanche', btrim(ligne), NULL, 'classique'
FROM regexp_split_to_table($cartes$
un pigeon qui négocie
une raclette en plein mois d'août
le silence gênant après une blague
ma tante et son diaporama de vacances
une chaussette orpheline
un poney sous-estimé
la dernière part de pizza
un concombre avec des lunettes de soleil
le slip porte-bonheur de papi
une moquette dans une salle de bains
un barbecue sous la pluie
la voix du répondeur
un canard en plastique très autoritaire
des claquettes avec des chaussettes
une sieste de quatre heures
un clown au chômage technique
le bruit du modem en 1999
une licorne en surpoids
un stagiaire oublié au sous-sol
la photocopieuse du troisième étage
un gilet jaune fluo en soirée
une tarte lancée avec amour
le petit doigt de pied contre la table basse
un escargot pressé
une chorale de castors
un sudoku impossible
mon ancien prof de flûte
le fond du sac de chips
une perruque emportée par le vent
un parapluie qui se retourne
un lama assis dans le métro
la collection de timbres du voisin
un tuto de douze minutes pour ouvrir un bocal
des cornichons à volonté
une demande en mariage au rayon surgelés
un kayak dans un couloir
le câlin beaucoup trop long du patron
une armée de grands-mères
un yaourt périmé depuis 2014
les chaussettes très sèches d'une duchesse
un dentiste passionné
un sanglier en trottinette
une soirée diapositives
le chat qui juge tout le monde
un fromage qui bouge encore
un trombone tordu
la danse des canards au ralenti
des vacances en famille dans un camping-car trop petit
un mime bavard
une énorme flaque
le code du wifi
un nain de jardin en cavale
la playlist honteuse de mon père
un homard en laisse
une poignée de main moite
un ventilateur émotionnel
mon double maléfique
un horoscope écrit par un stagiaire
une crêpe collée au plafond
un déguisement de brocoli
la patience d'une caissière un samedi
un tricot qui gratte
des miettes dans le lit
le GPS qui boude
une loutre diplômée
un ascenseur en musique
un bisou qui claque
la recette secrète de la cantine
un discours de quarante minutes
une moustache dessinée au feutre
un marabout remboursé
le cousin qui a une idée de business
un jacuzzi tiède
une invasion de coccinelles
un pull de Noël en juillet
la sonnerie du téléphone aux obsèques
un perroquet qui répète tout
une paille en papier toute molle
le grand méchant flou
un hamster sous pression
des pâtes au ketchup
une cape trop longue
un selfie raté avec un cygne
la table des enfants au mariage
un code promo expiré
une valise à une seule roue
un fakir douillet
mon premier skyblog
un panda qui fait sa compta
le bouton « répondre à tous »
une tondeuse à six heures du matin
un karaoké sans musique
un croque-monsieur légendaire
la brosse à dents de quelqu'un d'autre
un chevalier allergique au métal
une flûte à bec électrique
des confettis dans les chaussures
un bain de pieds collectif
le mot « moelleux » chuchoté à l'oreille
une assiette de choux de Bruxelles
un vieux chewing-gum sous une table
un ninja bruyant
la météo marine lue avec émotion
un poisson rouge avec une bonne mémoire
un tracteur en centre-ville
une queue de quarante personnes
un fou rire pendant la minute de silence
la chaise qui grince
un kilo de paillettes
un vendeur de cuisines très motivé
une girafe dans une petite voiture
le numéro du service client
des chatons en costume trois-pièces
un sac de sacs
une omelette sentimentale
un robot de cuisine jaloux
la clé Allen en trop
un puzzle auquel il manque une pièce
une fanfare dans la chambre
un pirate qui a le mal de mer
le regard du chien pendant le repas
une trace de doigt sur l'écran
un cactus affectueux
des chaussures neuves un jour de pluie
un gendarme en rollers
la vengeance de la dinde
une galette sans fève
un abonnement à la salle de sport
un message vocal de sept minutes
une chauve-souris décorative
le mode d'emploi en finnois
un concours de grimaces
une tente qui s'ouvre toute seule
un bouledogue qui ronfle
le tiroir où l'on range n'importe quoi
une statue en beurre
un samouraï en pantoufles
des frites molles
un tapis volant en panne
la réunion de copropriété
une poule philosophe
un camembert dans la boîte aux lettres
un moustique à deux heures du matin
un doigt coincé dans une bouteille
une choucroute de l'espace
le maillot de bain de l'an dernier
un tatouage avec une faute d'orthographe
une cartouche d'encre à prix d'or
un ours en thalasso
la bise ratée
un pédalo à la dérive
une licence de poterie
un banquier attendri
des oignons qui font pleurer tout l'immeuble
un dauphin moqueur
une perceuse le dimanche
le vrai prénom de mon grand-père
un vampire végétarien
une bouée en forme de flamant rose
un e-mail envoyé trop vite
la baguette sous le bras
un grand saut dans une petite piscine
une théorie du complot sur les ronds-points
un vigile sensible
des bulles dans le jus de pomme
un cours de zumba improvisé
la télécommande perdue
un écureuil endetté
une porte où il fallait tirer
un gâteau de riz sans riz
mon futur ex-employeur
une épée en mousse
un poulpe qui applaudit
la ceinture après le repas de Noël
un tupperware sans couvercle
une momie qui se déroule
un camping municipal
un compliment très ambigu
des chips dans une bibliothèque
le chaînon manquant
une machine à café philosophe
un cheval à l'arrière d'un taxi
une affaire de moules-frites
un spectacle de marionnettes déprimées
la touche « échap »
un cochon d'Inde qui parle anglais
une odeur suspecte
un bronzage en forme de tee-shirt
un oreiller trop plat
une révolution menée par des tortues
le dernier rouleau de papier toilette
un roi sans royaume ni chaussettes
des jumeaux qui ne se ressemblent pas
une piñata pleine de factures
un accordéon à l'aube
la grasse matinée du siècle
un plombier poète
une cagoule tricotée main
un fantôme qui paie un loyer
un tabouret bancal
une orgie de clémentines
un faux départ
la danse de la pluie, version bureau
un bibliothécaire qui crie
des lentilles à la bougie
une marmotte insomniaque
un rendez-vous à la préfecture
le fameux petit vin de tonton
une glace tombée du cornet
un caniche en colère
un trampoline dans le salon
une blague expliquée trois fois
le plan B du plan B
un volcan en papier mâché
des cheveux dans le siphon
une promesse de campagne
un cascadeur prudent
la lumière du frigo
un gobelet réutilisable plein de regrets
une dictée surprise
un phoque à l'opéra
un sandwich triangle
une amitié avec un distributeur automatique
le troisième bis du groupe amateur
un peignoir beaucoup trop court
une brouette de compliments
un viking enrhumé
la file d'attente la plus lente
des gants de vaisselle élégants
un requin dans le petit bain
une bougie parfum vestiaire
un covoiturage avec un joueur de tuba
un arbitre corrompu par du chocolat
une grève des lutins
le générique de fin
un lit superposé pour adultes
une soupe à la fourchette
un astronaute qui a oublié ses clés
un congrès de sosies
la bonne excuse
une pelle et un alibi
un rond-point décoré avec amour
des souliers qui couinent
un hérisson câlin
une minute de gloire
un chocolat chaud renversé sur le clavier
un compte à rebours sans raison
la politesse excessive d'un majordome
une mouette voleuse
un colis laissé chez un inconnu
un orteil rebelle
une dent de sagesse pas très sage
le sourire du dentiste au moment de payer
un crocodile en peluche
des spaghettis coupés au couteau
une paire de jumelles et de mauvaises intentions
un détecteur de mensonges en promotion
un slow avec le comptable
une énigme sans réponse
un dictateur de deux ans et demi
la marche arrière en public
un bol de céréales en guise de dîner
une étagère montée à l'envers
un dragon qui n'arrive plus à cracher
un joueur de cornemuse sous ma fenêtre
une averse pile après le brushing
le bouton rouge interdit
des moufles pour envoyer des textos
un radis géant
une ovation pour rien
un mouton noir très chic
un chronomètre stressé
une séance de yoga avec des chèvres
la moitié d'un plan
un ticket de caisse de deux mètres
un sosie de moi, mais en mieux
une grenouille qui refuse le baiser
un bonnet de bain en public
une tempête dans un bol de soupe
un coussin péteur diplomatique
la cravate du dimanche
des applaudissements à l'atterrissage
un épouvantail trop amical
une mauvaise idée très bien présentée
un morse en costume
une carte de fidélité presque pleine
le petit train touristique
un monologue sur les cryptomonnaies
une fondue pour une personne
un paresseux en retard
la vaisselle de la semaine
un poisson pané en liberté
une compote à emporter
un duel de regards
un mammouth décongelé
une boîte de biscuits pleine de matériel de couture
le chant du coq en ville
un château gonflable crevé
des rollers en descente
une taupe avec une torche
un pantalon qui craque
une vie entière de mises à jour
un goût de reviens-y
un beignet dans la poche
$cartes$, '\n') AS ligne
WHERE btrim(ligne) <> '';

-- Cartes « hard » (humour noir). Elles s'AJOUTENT aux cartes classiques dans une room « hard »
-- (voir PartieRepository::preparerCartes) : seules, elles seraient trop peu nombreuses.
INSERT INTO carte_secours (couleur, texte, nb_trous, contenu)
SELECT 'noire', btrim(ligne), regexp_count(ligne, '____'), 'hard'
FROM regexp_split_to_table($cartes$
Mon testament est simple : je lègue à mes ennemis ____.
Le croque-mort a éclaté de rire en découvrant ____.
La dernière volonté du défunt : être enterré avec ____.
Mon foie a démissionné après ____.
Le médecin légiste est formel : la cause du décès, c'est ____.
Pour pimenter leur couple, ils ont essayé ____.
Au réveil, dans mon lit, il y avait ____ et aucune explication.
Mon ex a refait sa vie avec ____. Je lui souhaite bien du courage.
La veuve a séché ses larmes dès qu'elle a vu ____.
Mon psy prend sa retraite anticipée à cause d'un seul dossier : ____.
Sur ma tombe, je veux qu'on grave « ____ ».
Les pompiers ont mis trois heures à dégager ____.
La maison de retraite a confisqué ____ après la soirée de samedi.
La fin du monde a commencé avec ____. Franchement, on l'avait mérité.
Au buffet des obsèques, tout le monde s'est jeté sur ____.
L'hôpital s'excuse : à la place de l'appendice, on a retiré ____.
Mon enterrement de vie de célibataire : ____, puis la garde à vue.
Le notaire a lu à voix haute ____ et la famille s'est battue.
Ils se sont rencontrés autour d'un verre, séparés à cause d'un mot : ____.
Le diable m'a proposé ____ contre mon âme. J'ai demandé un reçu.
On a perdu les cendres. À la place, dans l'urne, il y a ____ et ____.
La crise de la cinquantaine : on quitte ____ pour ____.
J'ai déjà vaincu ____, ce n'est pas ____ qui va m'achever.
Le tueur en série du film a deux faiblesses : ____ et ____.
Les trois étapes du deuil : ____, ____ et ____.
Mon bilan de l'année : ____, ____ et une convocation.
Ma mère a trouvé ____ dans ma table de nuit. Elle a juste dit : « ____ ».
Le pire moment pour proposer un plan à trois, c'est ____.
Mon dernier rencard s'est terminé aux urgences. Le coupable : ____.
Sur mon profil de rencontre, ma bio dit juste : « ____ ».
Le préservatif a lâché, mais au moins on a eu ____.
J'ai appelé mon ex à 3 h du matin pour lui raconter ____.
La vraie raison de mon divorce : ____.
Mon historique de navigation privée : 90 % ____, 10 % regrets.
Au moment le plus intense, elle a crié « ____ ». J'ai perdu tous mes moyens.
Au réveillon, tonton a sorti ____ devant toute la famille.
La spécialité du club libertin du coin : ____.
Le kit de survie du lendemain de soirée : ____ et ____.
Ce que je n'ose pas dire à mon médecin : ____.
J'ai été viré pour ____ près de la machine à café.
Le secret d'un couple qui dure : ____ tous les dimanches.
Ma belle-mère a découvert ____ dans mon téléphone.
Dans le sex-shop, le vendeur m'a chaudement recommandé ____.
La police a retrouvé chez moi ____ et ____. Je peux tout expliquer.
Après trois verres, je deviens ____.
Notre nuit de noces a été gâchée par ____.
Le jour le plus humiliant de ma vie : ____.
Mon coloc a une seule règle : jamais ____ dans la douche.
J'ai vendu ____ pour payer mon loyer. Aucun regret.
Le Kamasutra a oublié une position : ____.
Rien ne vaut ____ pour être sûr de ne jamais avoir de deuxième rendez-vous.
Ma prière du soir : « Pitié, faites que personne ne retrouve ____ ».
Le dernier message de mon téléphone avant l'accident : « ____ ».
À l'enterrement, le prêtre a fait un malaise en voyant ____.
Le vrai fantasme de mon patron, c'est ____.
Ce soir, au menu : ____, ____ et une grosse dose de remords.
$cartes$, '\n') AS ligne
WHERE btrim(ligne) <> '';

INSERT INTO carte_secours (couleur, texte, nb_trous, contenu)
SELECT 'blanche', btrim(ligne), NULL, 'hard'
FROM regexp_split_to_table($cartes$
un cercueil d'occasion
la gueule de bois du siècle
le testament modifié la veille
un enterrement avec karaoké
une nuit en garde à vue
un plan à trois annulé faute de participants
des menottes en fourrure sans la clé
un squelette dans le placard, littéralement
la faucheuse en arrêt maladie
une croisière avec les cendres de papi
un corbillard en double file
le rein que je n'utilise pas
un exorcisme à domicile
un ex qui revient tous les ans comme la grippe
une cuite au vin de messe
un strip-tease interrompu par une crampe
le frigo d'un tueur en série
une pierre tombale avec une faute
une assurance décès offerte à la Saint-Valentin
la soirée dont personne ne parle
un huissier en caleçon
une descente de police pendant la raclette
le sous-sol insonorisé du voisin
un divorce par texto
une pelle, du ruban adhésif et un sourire
un dernier verre, puis onze autres
la honte transmise de père en fils
un chirurgien qui dit « oups »
une autopsie en direct
un sex-toy oublié sous tension
le club des veufs joyeux
une secte sympa avec piscine
un pacte avec le diable en petits caractères
un crash-test avec belle-maman
des antidépresseurs goût fraise
un fossoyeur qui creuse trop vite
la vidéo que je pensais avoir effacée
un vomi stratégique
une vasectomie en promotion
un bourreau en burn-out
le string du notaire
une épitaphe sponsorisée
un faux certificat de décès
une potence en kit
le septième mari disparu
une amputation par erreur
un club libertin désespérément vide
des adieux beaucoup trop longs
un poltergeist lubrique
la tournée des bars du quartier, à l'envers
une invitation à mon propre enterrement
un héritage uniquement composé de dettes
un détartrage sans anesthésie
une apocalypse un lundi matin
des préliminaires de quatre secondes
un alibi en carton
la liste de mes ennemis, triée par ordre alphabétique
un organe non identifié
une petite mort et un gros ronflement
un accident de fondue
un éloge funèbre improvisé
une prise d'otages au buffet
un body-painting au foie gras
une réanimation très gênante
un purgatoire avec salle d'attente
l'odeur du lendemain de raclette
des larmes pendant l'acte
le préservatif de secours de 2014
une sextape filmée en 144p
des préservatifs goût kebab
un tatouage intime raté
un pet pendant la minute de silence
une diarrhée en plein entretien d'embauche
une photo de mon entrejambe envoyée au groupe de la famille
le groupe de discussion de la famille
un fétichiste des pieds très motivé
un gode oublié dans la valise à la douane
la levrette du dimanche soir
un orgasme simulé avec beaucoup trop d'enthousiasme
un vibromasseur bloqué en mode turbo
un plan à trois avec le livreur de sushis
un poil pubien dans la fondue
un suppositoire mal orienté
un réveil à côté d'un parfait inconnu
un inconnu tout nu dans ma baignoire
la culotte de la voisine dans ma machine à laver
un massage avec « finition »
un coup d'un soir qui dure depuis trois ans
un chéri qui crie le nom de son ex
une photo intime que personne n'a demandée
des hémorroïdes de compétition
les toilettes du festival le troisième jour
une épilation du maillot qui a mal tourné
un bébé surprise à 45 ans
une pension alimentaire pour trois ex
un test de paternité en direct à la télé
un réveil en caleçon au milieu d'un rond-point
une gueule de bois avec amnésie totale
le pipi au lit à 30 ans
un sous-vêtement comestible périmé
les petites pilules bleues de papi
une boîte à chaussures pleine de photos compromettantes
un compte secret de photos de pieds
un appel vidéo décroché aux toilettes
une soirée mousse en maison de retraite
un rot au moment de dire « oui »
le coffre de la voiture, encore humide
une cave aménagée sans fenêtre
une liste de noms barrés au feutre rouge
un parachute qui ne s'ouvre pas
un don d'organes un peu trop anticipé
le chat qui a commencé à manger le défunt
un remariage le lendemain des obsèques
une famille qui se dispute l'héritage devant le cercueil ouvert
un coma éthylique le premier jour de stage
une tête de lit qui tape contre le mur du voisin
un voisin qui tape au mur en rythme
des cris de chèvre au moment de l'orgasme
un toucher rectal surprise
un sex-toy qui se déclenche en pleine réunion
un dossier « Factures » qui ne contient aucune facture
un épilateur électrique sur une zone sensible
des draps qu'il vaut mieux brûler
un rapport de 45 secondes, préliminaires compris
un fantasme de pompier beaucoup trop précis
la cave de mon oncle, dont on ne parle jamais
des toilettes bouchées chez la belle-famille
un pantalon qui craque au niveau des fesses en pleine présentation
la drague au crématorium
un body en latex trop petit d'une taille
une webcam restée allumée
le lubrifiant à la place de la crème solaire
un plan cul avec le prof de philo
une capote coincée quelque part
un massage des pieds qui dérape
$cartes$, '\n') AS ligne
WHERE btrim(ligne) <> '';
