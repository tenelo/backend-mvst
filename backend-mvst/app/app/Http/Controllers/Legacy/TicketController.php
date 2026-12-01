<?php

namespace App\Http\Controllers\Legacy;

use App\Http\Controllers\Controller;
use App\Services\ResolveurAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TicketController extends Controller
{
    /**
     * Plafond serveur sur "limit" pour recuperation_mes_tickets.php (audit
     * performance, tache 3). N'affecte aucun autre endpoint.
     */
    private const LIMIT_MAX_TICKETS = 100;

    /**
     * Equivalent de etatTicket.php.
     * POST JSON. documentId+place obligatoires.
     * LIMIT 1 sans ORDER BY dans le PHP source : reproduit a l'identique (le
     * choix de la ligne retournee n'est pas garanti si plusieurs correspondent,
     * mais ca ne devrait pas arriver en pratique).
     */
    public function etatTicket(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);
            if (! isset($data['documentId']) || ! isset($data['place'])) {
                return response()->json(['success' => false, 'message' => 'Paramètres manquants'], 200);
            }

            $rows = DB::select(
                'SELECT "etatScanne" FROM "Tickets" WHERE "documentId" = :documentId AND place = :place LIMIT 1',
                ['documentId' => $data['documentId'], 'place' => $data['place']]
            );
            $ticket = $rows[0] ?? null;

            if ($ticket) {
                return response()->json(['success' => true, 'etatScanne' => $ticket->etatScanne], 200);
            }

            return response()->json(['success' => false, 'message' => 'Ticket non trouvé'], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * Equivalent de mesTicketsScannes.php.
     * POST JSON. documentId+gare obligatoires.
     */
    public function mesTicketsScannes(Request $request): JsonResponse
    {
        $admin = app(ResolveurAdminService::class)->resoudreAdmin($request);
        if (! $admin) {
            return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
        }

        try {
            $data = json_decode($request->getContent(), true);
            if (! isset($data['documentId'])) {
                return response()->json(['success' => false, 'message' => 'Paramètres manquants'], 200);
            }

            $gare = $admin->role === 'superadmin' ? ($data['gare'] ?? null) : $admin->gare;

            if ($admin->role !== 'superadmin' && ! $gare) {
                return response()->json(['success' => false, 'message' => 'Paramètre manquant : gare'], 200);
            }

            $filtreGare = $gare !== null ? 'AND depart = :gare' : '';
            $bindGare = $gare !== null ? ['gare' => $gare] : [];

            $tickets = DB::select(
                'SELECT * FROM "Tickets"
                 WHERE "documentId" = :documentId
                 '.$filtreGare.'
                 AND "etatScanne" = \'scanné\'
                 ORDER BY "scanneDate" DESC',
                array_merge($bindGare, ['documentId' => $data['documentId']])
            );

            return response()->json(['success' => true, 'tickets' => $tickets], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * Equivalent de superadmin_mesTicketsScannes.php.
     * POST JSON. documentId obligatoire (pas de filtre gare -- version large).
     */
    public function superadminMesTicketsScannes(Request $request): JsonResponse
    {
        $admin = app(ResolveurAdminService::class)->exigerSuperadmin($request);
        if (! $admin) {
            return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
        }

        try {
            $data = json_decode($request->getContent(), true);
            if (! isset($data['documentId'])) {
                return response()->json(['success' => false, 'message' => 'Paramètre manquant'], 200);
            }

            $tickets = DB::select(
                'SELECT * FROM "Tickets"
                 WHERE "documentId" = :documentId
                 AND "etatScanne" = \'scanné\'
                 ORDER BY "scanneDate" DESC',
                ['documentId' => $data['documentId']]
            );

            return response()->json(['success' => true, 'tickets' => $tickets], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * Equivalent de ticketsAscanner.php.
     * POST JSON. gare obligatoire (pas de documentId).
     */
    public function ticketsAscanner(Request $request): JsonResponse
    {
        $admin = app(ResolveurAdminService::class)->resoudreAdmin($request);
        if (! $admin) {
            return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
        }

        try {
            $data = json_decode($request->getContent(), true);
            $gare = $admin->role === 'superadmin' ? ($data['gare'] ?? null) : $admin->gare;

            $dateDuJour = date('Y-m-d');

            if ($gare) {
                $tickets = DB::select(
                    'SELECT * FROM "Tickets"
                     WHERE "datePourCalcule" >= :dateDuJour
                     AND depart = :gare
                     ORDER BY "datePourCalcule" ASC, heure ASC',
                    ['dateDuJour' => $dateDuJour, 'gare' => $gare]
                );
            } else {
                $tickets = DB::select(
                    'SELECT * FROM "Tickets"
                     WHERE "datePourCalcule" >= :dateDuJour
                     ORDER BY "datePourCalcule" ASC, heure ASC',
                    ['dateDuJour' => $dateDuJour]
                );
            }

            return response()->json(['success' => true, 'tickets' => $tickets], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * Equivalent de superadmin_ticketsAscanner.php.
     * GET, aucun parametre (pas de filtre gare -- version large).
     */
    public function superadminTicketsAscanner(Request $request): JsonResponse
    {
        $admin = app(ResolveurAdminService::class)->exigerSuperadmin($request);
        if (! $admin) {
            return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
        }

        try {
            $dateDuJour = date('Y-m-d');

            $tickets = DB::select(
                'SELECT * FROM "Tickets"
                 WHERE "datePourCalcule" >= :dateDuJour
                 ORDER BY "datePourCalcule" ASC, heure ASC',
                ['dateDuJour' => $dateDuJour]
            );

            return response()->json(['success' => true, 'tickets' => $tickets], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * Equivalent de ticketsDuJour.php.
     * POST JSON. documentId+gare obligatoires.
     * Nom trompeur (deja signale phase 1) : ne filtre par aucune date.
     */
    public function ticketsDuJour(Request $request): JsonResponse
    {
        $admin = app(ResolveurAdminService::class)->resoudreAdmin($request);
        if (! $admin) {
            return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
        }

        try {
            $data = json_decode($request->getContent(), true);
            if (! isset($data['documentId'])) {
                return response()->json(['success' => false, 'message' => 'Paramètres manquants'], 200);
            }

            $gare = $admin->role === 'superadmin' ? ($data['gare'] ?? null) : $admin->gare;

            if (! $gare) {
                return response()->json(['success' => false, 'message' => 'Paramètre manquant : gare'], 200);
            }

            $tickets = DB::select(
                'SELECT * FROM "Tickets"
                 WHERE "documentId" = :documentId
                 AND depart = :gare
                 ORDER BY "dateDeCreation" DESC',
                ['documentId' => $data['documentId'], 'gare' => $gare]
            );

            return response()->json(['success' => true, 'tickets' => $tickets], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * Equivalent de ticketsDuJourScannes.php.
     * POST JSON. date+gare obligatoires.
     */
    public function ticketsDuJourScannes(Request $request): JsonResponse
    {
        $admin = app(ResolveurAdminService::class)->resoudreAdmin($request);
        if (! $admin) {
            return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
        }

        try {
            $data = json_decode($request->getContent(), true);
            if (! isset($data['date'])) {
                return response()->json(['success' => false, 'message' => 'Paramètres manquants'], 200);
            }

            $gare = $admin->role === 'superadmin' ? ($data['gare'] ?? null) : $admin->gare;

            if ($admin->role !== 'superadmin' && ! $gare) {
                return response()->json(['success' => false, 'message' => 'Paramètre manquant : gare'], 200);
            }

            $filtreGare = $gare !== null ? 'AND depart = :gare' : '';
            $bindGare = $gare !== null ? ['gare' => $gare] : [];

            $tickets = DB::select(
                'SELECT * FROM "Tickets"
                 WHERE "scanneDate"::date = :date
                 AND "etatScanne" = \'scanné\'
                 '.$filtreGare.'
                 ORDER BY "scanneDate" DESC',
                array_merge($bindGare, ['date' => $data['date']])
            );

            return response()->json(['success' => true, 'tickets' => $tickets], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * Equivalent de tableauAdmin.php.
     * POST JSON. annee+gare obligatoires.
     */
    public function tableauAdmin(Request $request): JsonResponse
    {
        $admin = app(ResolveurAdminService::class)->resoudreAdmin($request);
        if (! $admin) {
            return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
        }

        try {
            $data = json_decode($request->getContent(), true);
            if (! isset($data['annee'])) {
                return response()->json(['success' => false, 'message' => 'Paramètres manquants'], 200);
            }

            $gare = $admin->role === 'superadmin' ? ($data['gare'] ?? null) : $admin->gare;

            if (! $gare) {
                return response()->json(['success' => false, 'message' => 'Paramètre manquant : gare'], 200);
            }

            $tickets = DB::select(
                'SELECT t.* FROM "Tickets" t
                 JOIN "Departs" d ON t."documentId" = d."documentId"
                 WHERE d.annee = :annee
                 AND t.depart = :gare
                 ORDER BY t."dateDeCreation" DESC',
                ['annee' => $data['annee'], 'gare' => $gare]
            );

            return response()->json(['success' => true, 'tickets' => $tickets], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * Equivalent de placesAssises.php.
     * POST JSON. documentId obligatoire.
     * Pas de filtre sur "statut" (deja signale phase 1, point D5) : inclut tous
     * les tickets quel que soit leur statut, pas seulement "valide".
     */
    public function placesAssises(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);
            if (! isset($data['documentId'])) {
                return response()->json(['success' => false, 'message' => 'Paramètre manquant'], 200);
            }

            $documentId = $data['documentId'];
            $idUtilisateur = $data['idUtilisateur'] ?? null;

            $places = DB::select(
                'SELECT nom, telephone, depart, destination, place, "idUtilisateur"
                 FROM "Tickets"
                 WHERE "documentId" = :documentId AND statut = \'valide\'
                 ORDER BY place ASC',
                ['documentId' => $documentId]
            );

            $placesVendues = array_map(fn ($p) => (int) $p->place, $places);

            $placesFormatees = array_map(function ($p) use ($idUtilisateur) {
                return (object) [
                    'nom' => $p->nom,
                    'telephone' => $p->telephone,
                    'depart' => $p->depart,
                    'destination' => $p->destination,
                    'place' => (int) $p->place,
                    'estAMoi' => ($idUtilisateur !== null && $p->idUtilisateur === $idUtilisateur),
                ];
            }, $places);

            $departRow = DB::selectOne(
                'SELECT "placesChoisies" FROM "Departs" WHERE "documentId" = :documentId',
                ['documentId' => $documentId]
            );

            if ($departRow && $departRow->placesChoisies !== null && $departRow->placesChoisies !== '') {
                $decoded = json_decode($departRow->placesChoisies, true);
                $placesEnCours = is_array($decoded) ? $decoded : [];

                foreach ($placesEnCours as $place) {
                    $place = (int) $place;
                    if (! in_array($place, $placesVendues, true)) {
                        $placesFormatees[] = (object) [
                            'nom' => null,
                            'telephone' => null,
                            'depart' => null,
                            'destination' => null,
                            'place' => $place,
                            'estAMoi' => false,
                        ];
                    }
                }
            }

            return response()->json(['success' => true, 'places' => $placesFormatees], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * Equivalent de ajouterTickets.php.
     * POST JSON. documentId+places(array) obligatoires (isset verifie) ; les autres
     * champs (idUtilisateur, nom, telephone, date, heure, depart, destination,
     * prixDuTicket, datePourCalcule) sont lus SANS isset() dans le PHP source (deja
     * signale en phase 1, B11) : lus ici avec ?? null (meme decision deja validee
     * qu'aux points 10/13/16), un champ absent devient NULL en base au lieu de
     * casser le JSON avec un warning.
     *
     * SECURITE (audit performance, tache 2, 26/08/2026) : "prixDuTicket" n'est
     * PLUS pris depuis le payload client. Il est recalcule cote serveur a partir
     * de "Lignes" (depart+destination+type), la table qui correspond structurellement
     * aux champs recus (depart/destination separes, comme "Lignes", contrairement a
     * "PrixDesTickets" qui n'a qu'une colonne "axe" texte). Choix documente, pas
     * tranche definitivement : la question de la table de reference (Lignes vs
     * PrixDesTickets, deja ouverte en phase 1 point D3, les deux ayant des prix
     * divergents en prod) reste a valider.
     *
     * Correction de l'enonce de la tache : contrairement a ce qui etait suppose,
     * LignePrixController ne trie/normalise PAS depart/destination pour dedupliquer
     * les deux sens d'un trajet -- verifie par lecture du code (aucun tri) et par
     * les donnees reelles ("Ferké→Abidjan" id=2 et "Abidjan→Ferké" id=5 sont deux
     * lignes distinctes, prix differents possibles). Le lookup ci-dessous filtre
     * donc par depart/destination EXACTS, dans le sens recu, sans normalisation.
     *
     * SECURITE (correctif double-vente, 28/08/2026, cf. A_REVOIR.md) : la
     * limitation "aucun verrou, aucune verification que les places sont
     * libres" (rapport phase 1, B2) n'est plus vraie. Chaque place demandee
     * doit desormais figurer dans Departs.placesChoisies pour ce documentId
     * (verifie sous verrou FOR UPDATE, coherent avec choisirPlace/
     * libererPlaces/purgerPlacesTemporaires cote mvst-socket), sinon rejet
     * explicite avant toute ecriture. "statut" n'est plus non plus lu depuis
     * le payload client (toujours 'valide' en dur) : un statut arbitraire
     * aurait pu casser le filtre WHERE statut='valide' utilise par la purge
     * et par l'index UNIQUE anti double-vente. La violation de cet index
     * (idx_tickets_doc_place_valide) est interceptee explicitement pour un
     * message clair, au lieu de l'erreur SQL brute par defaut du fichier.
     */
    public function ajouterTickets(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            if (! isset($data['documentId']) || ! isset($data['places'])) {
                return response()->json(['success' => false, 'message' => 'Paramètres manquants'], 200);
            }

            $documentId = $data['documentId'];
            $idUtilisateur = $data['idUtilisateur'] ?? null;
            $nom = $data['nom'] ?? null;
            $telephone = $data['telephone'] ?? null;
            $date = $data['date'] ?? null;
            $heure = $data['heure'] ?? null;
            $depart = $data['depart'] ?? null;
            $destination = $data['destination'] ?? null;
            $places = $data['places'];
            // statut n'est plus lu du payload client : un Ticket cree ici est
            // toujours 'valide' (reservation = paiement, tant que le paiement
            // en ligne n'est pas integre). Empeche une valeur inattendue de
            // casser le filtre WHERE statut='valide' (purge + index UNIQUE).
            $statut = 'valide';
            $etatScanne = $data['etatScanne'] ?? 'nonScanné';
            $datePourCalcule = substr($data['datePourCalcule'] ?? '', 0, 10);
            $typeVoyage = $data['typeVoyage'] ?? 'standard';

            if (empty($places) || ! is_array($places)) {
                return response()->json(['success' => false, 'message' => 'Aucune place fournie'], 200);
            }

            $ligneReelle = DB::selectOne(
                'SELECT prix FROM "Lignes" WHERE depart = :depart AND destination = :destination AND type = :type AND prix > 0 LIMIT 1',
                ['depart' => $depart, 'destination' => $destination, 'type' => $typeVoyage]
            );

            if (! $ligneReelle) {
                return response()->json(['success' => false, 'message' => 'Aucun tarif ne correspond à cet axe/type de voyage'], 200);
            }

            $prixDuTicket = (int) $ligneReelle->prix;

            // Compte les ventes valides AVANT cette transaction (pour detecter le franchissement du palier d'alerte).
            $nbVendusAvantRow = DB::selectOne(
                'SELECT COUNT(*) AS n FROM "Tickets" WHERE "documentId" = :d AND statut = \'valide\' AND "typeVoyage" = :t',
                ['d' => $documentId, 't' => $typeVoyage]
            );
            $nbVendusAvant = (int) ($nbVendusAvantRow->n ?? 0);

            DB::beginTransaction();

            // Verification de possession : chaque place demandee doit etre
            // presente dans Departs.placesChoisies pour ce documentId.
            // Verrou tenu pour la duree de la transaction, coherent avec
            // choisirPlace/libererPlaces/purgerPlacesTemporaires.
            $departRow = DB::selectOne(
                'SELECT "placesChoisies" FROM "Departs" WHERE "documentId" = :documentId FOR UPDATE',
                ['documentId' => $documentId]
            );

            $placesDetenues = [];
            if ($departRow && $departRow->placesChoisies !== null && $departRow->placesChoisies !== '') {
                $decoded = json_decode($departRow->placesChoisies, true);
                $placesDetenues = is_array($decoded) ? $decoded : [];
            }

            $placesNonDetenues = array_filter($places, fn ($p) => ! in_array((int) $p, $placesDetenues, true));

            if (! empty($placesNonDetenues)) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'code' => 'places_expirees',
                    'message' => 'Place(s) non réservée(s) ou expirée(s) : '.implode(', ', $placesNonDetenues),
                ], 200);
            }

            foreach ($places as $place) {
                DB::insert(
                    'INSERT INTO "Tickets"
                        ("documentId", "idUtilisateur", nom, telephone, date, heure,
                         depart, destination, "prixDuTicket", place, "etatScanne",
                         statut, "datePourCalcule", "scanneDate", "dateDeCreation", "typeVoyage")
                    VALUES
                        (:documentId, :idUtilisateur, :nom, :telephone, :date, :heure,
                         :depart, :destination, :prixDuTicket, :place, :etatScanne,
                         :statut, :datePourCalcule, \'\', NOW(), :typeVoyage)',
                    [
                        'documentId' => $documentId,
                        'idUtilisateur' => $idUtilisateur,
                        'nom' => $nom,
                        'telephone' => $telephone,
                        'date' => $date,
                        'heure' => $heure,
                        'depart' => $depart,
                        'destination' => $destination,
                        'prixDuTicket' => $prixDuTicket,
                        'place' => (int) $place,
                        'etatScanne' => $etatScanne,
                        'statut' => $statut,
                        'datePourCalcule' => $datePourCalcule,
                        'typeVoyage' => $typeVoyage,
                    ]
                );
            }

            DB::commit();

            // Notification temps reel best-effort (brique 2) : $depart deja
            // disponible depuis le payload, pas de requete supplementaire.
            $this->notifierSynthese($depart);
            $this->verifierAlerteAffluence($documentId, $typeVoyage, $depart, $destination, $heure, $date, $nbVendusAvant);

            return response()->json(['success' => true, 'message' => 'Tickets ajoutés avec succès'], 200);
        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            if (str_contains($e->getMessage(), 'idx_tickets_doc_place_valide')) {
                return response()->json(['success' => false, 'code' => 'places_vendues', 'message' => 'Une ou plusieurs places viennent d\'être vendues à quelqu\'un d\'autre. Merci de réessayer.'], 200);
            }

            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * Equivalent de misAjourEtatScanne.php.
     * POST JSON. documentId+idUtilisateur+place obligatoires.
     *
     * CORRIGE (audit anti-double-scan, cf. A_REVOIR.md) : l'UPDATE etait
     * auparavant inconditionnel (jamais de verification de rowCount), un
     * ticket deja scanne pouvait etre re-scanne indefiniment, avec la meme
     * reponse success:true a chaque fois. Desormais l'UPDATE est
     * conditionnel (statut='valide' AND etatScanne='nonScanné') et le
     * rowCount affecte est utilise pour distinguer 3 cas : scan reussi,
     * deja scanne, ou introuvable (via un SELECT cible en cas de 0 ligne
     * modifiee).
     */
    public function misAjourEtatScanne(Request $request): JsonResponse
    {
        $admin = app(ResolveurAdminService::class)->resoudreAdmin($request);
        if (! $admin) {
            return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
        }

        try {
            $data = json_decode($request->getContent(), true);

            if (! isset($data['documentId']) || ! isset($data['idUtilisateur']) || ! isset($data['place'])) {
                return response()->json(['success' => false, 'message' => 'Paramètres manquants'], 200);
            }

            $documentId = $data['documentId'];
            $idUtilisateur = $data['idUtilisateur'];
            $place = (int) $data['place'];
            $scanneDate = date('Y-m-d H:i:s');

            $estSuperadmin = $admin->role === 'superadmin';
            $gareAdmin = $admin->gare;

            $filtreGareUpdate = $estSuperadmin ? '' : ' AND depart = :gare';
            $paramsUpdate = [
                'scanneDate' => $scanneDate,
                'documentId' => $documentId,
                'idUtilisateur' => $idUtilisateur,
                'place' => $place,
            ];
            if (! $estSuperadmin) {
                $paramsUpdate['gare'] = $gareAdmin;
            }

            // UPDATE conditionnel : ne marque QUE si le ticket est valide et
            // pas deja scanne. rowCount = nb de lignes reellement modifiees.
            $affected = DB::update(
                'UPDATE "Tickets"
                 SET "etatScanne" = \'scanné\', "scanneDate" = :scanneDate
                 WHERE "documentId" = :documentId
                   AND "idUtilisateur" = :idUtilisateur
                   AND place = :place
                   AND statut = \'valide\'
                   AND "etatScanne" = \'nonScanné\''.$filtreGareUpdate,
                $paramsUpdate
            );

            if ($affected > 0) {
                $departRow = DB::selectOne(
                    'SELECT depart FROM "Departs" WHERE "documentId" = :docId',
                    ['docId' => $documentId]
                );
                $this->notifierSynthese($departRow->depart ?? null);

                return response()->json([
                    'success' => true,
                    'etat' => 'scanne',
                    'message' => 'Ticket validé',
                ], 200);
            }

            // 0 ligne modifiee : soit deja scanne, soit introuvable (ou hors gare).
            $filtreGareSelect = $estSuperadmin ? '' : ' AND depart = :gare';
            $paramsSelect = [
                'documentId' => $documentId,
                'idUtilisateur' => $idUtilisateur,
                'place' => $place,
            ];
            if (! $estSuperadmin) {
                $paramsSelect['gare'] = $gareAdmin;
            }

            $rows = DB::select(
                'SELECT "etatScanne" FROM "Tickets"
                 WHERE "documentId" = :documentId
                   AND "idUtilisateur" = :idUtilisateur
                   AND place = :place
                   AND statut = \'valide\''.$filtreGareSelect.'
                 LIMIT 1',
                $paramsSelect
            );

            if (empty($rows)) {
                return response()->json([
                    'success' => false,
                    'etat' => 'introuvable',
                    'message' => 'Ticket introuvable',
                ], 200);
            }

            return response()->json([
                'success' => false,
                'etat' => 'deja_scanne',
                'message' => 'Ticket déjà scanné',
            ], 200);

        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * Equivalent de suppressionTickets.php.
     * POST JSON, deux modes : "dates" (array, liste des tickets) ou
     * action="supprimer"+"id" (DELETE). Le PHP source ne rejette pas les methodes
     * non-POST au niveau HTTP, il retombe juste sur "Action non reconnue" : route
     * enregistree en ANY pour rester fidele.
     *
     * ATTENTION (deja signalee phase 1, B5) : la clause IN(...) est construite avec
     * un nombre de placeholders egal a count($dates), sans plafond. Reproduit a
     * l'identique. Le DELETE ne resynchronise jamais Departs.placesChoisies /
     * PlacesTemporaires (deja signale phase 1, B2) : aucune correction ajoutee.
     */
    public function suppressionTickets(Request $request): JsonResponse
    {
        $admin = app(ResolveurAdminService::class)->resoudreAdmin($request);
        if (! $admin) {
            return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
        }

        try {
            $data = json_decode($request->getContent(), true);
            $method = $request->method();
            $estSuperadmin = $admin->role === 'superadmin';
            $gareAdmin = $admin->gare;

            if ($method === 'POST' && isset($data['dates'])) {
                $dates = $data['dates'];
                $placeholders = implode(',', array_fill(0, count($dates), '?'));

                if ($estSuperadmin) {
                    $tickets = DB::select(
                        "SELECT * FROM \"Tickets\" WHERE date IN ($placeholders) ORDER BY \"dateDeCreation\" DESC",
                        $dates
                    );
                } else {
                    $params = array_merge($dates, [$gareAdmin]);
                    $tickets = DB::select(
                        "SELECT * FROM \"Tickets\" WHERE date IN ($placeholders) AND depart = ? ORDER BY \"dateDeCreation\" DESC",
                        $params
                    );
                }

                return response()->json(['success' => true, 'tickets' => $tickets], 200);
            }

            if ($method === 'POST' && isset($data['action']) && $data['action'] === 'supprimer') {
                $id = (int) ($data['id'] ?? 0);

                if ($estSuperadmin) {
                    $supprimes = DB::delete('DELETE FROM "Tickets" WHERE id = :id', ['id' => $id]);
                } else {
                    $supprimes = DB::delete('DELETE FROM "Tickets" WHERE id = :id AND depart = :gare', ['id' => $id, 'gare' => $gareAdmin]);
                }

                if ($supprimes === 0) {
                    return response()->json(['success' => false, 'message' => 'Ticket introuvable ou hors de votre gare'], 200);
                }

                return response()->json(['success' => true, 'message' => 'Ticket supprimé'], 200);
            }

            return response()->json(['success' => false, 'message' => 'Action non reconnue'], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * Equivalent de recuperation_mes_tickets.php.
     * POST JSON. idUtilisateur obligatoire ; offset/limit optionnels (defaut 0/30).
     *
     * PLAFOND SERVEUR (audit performance, tache 3, 26/08/2026) : "limit" reste
     * a 30 par defaut (comportement inchange), mais ne peut plus depasser
     * self::LIMIT_MAX_TICKETS quelle que soit la valeur envoyee par le client
     * (deja signale en phase 1 comme non borne). "offset" n'est pas touche.
     */
    public function recuperationMesTickets(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            if (! isset($data['idUtilisateur'])) {
                return response()->json(['success' => false, 'message' => 'Paramètre manquant : idUtilisateur'], 200);
            }

            $idUtilisateur = $data['idUtilisateur'];
            $offset = isset($data['offset']) ? (int) $data['offset'] : 0;
            $limit = isset($data['limit']) ? (int) $data['limit'] : 30;
            $limit = min($limit, self::LIMIT_MAX_TICKETS);

            $total = (int) DB::selectOne(
                'SELECT COUNT(*) as total FROM "Tickets" WHERE "idUtilisateur" = :idUtilisateur',
                ['idUtilisateur' => $idUtilisateur]
            )->total;

            $tickets = DB::select(
                'SELECT
                    "documentId",
                    "idUtilisateur",
                    nom,
                    telephone,
                    date,
                    heure,
                    depart,
                    destination,
                    place,
                    "etatScanne",
                    "prixDuTicket",
                    statut,
                    "datePourCalcule"::text,
                    "typeVoyage"
                FROM "Tickets"
                WHERE "idUtilisateur" = :idUtilisateur
                ORDER BY "dateDeCreation" DESC
                LIMIT :limit OFFSET :offset',
                ['idUtilisateur' => $idUtilisateur, 'limit' => $limit, 'offset' => $offset]
            );

            return response()->json(['success' => true, 'tickets' => $tickets, 'total' => $total], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * Equivalent de recuperation_mes_tickets_tableau.php.
     * Variante de recuperationMesTickets avec limit par defaut 100 et colonnes
     * supplementaires (scanneDate, dateDeCreation). Lecture seule.
     */
    public function recuperationMesTicketsTableau(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            if (! isset($data['idUtilisateur'])) {
                return response()->json(['success' => false, 'message' => 'Paramètre manquant : idUtilisateur'], 200);
            }

            $idUtilisateur = $data['idUtilisateur'];
            $offset = isset($data['offset']) ? (int) $data['offset'] : 0;
            $limit = isset($data['limit']) ? (int) $data['limit'] : 100;

            $total = (int) DB::selectOne(
                'SELECT COUNT(*) as total FROM "Tickets" WHERE "idUtilisateur" = :idUtilisateur',
                ['idUtilisateur' => $idUtilisateur]
            )->total;

            $tickets = DB::select(
                'SELECT
                    t."documentId",
                    t."idUtilisateur",
                    t.nom,
                    t.telephone,
                    t.date,
                    t.heure,
                    t.depart,
                    t.destination,
                    t.place,
                    t."etatScanne",
                    t."prixDuTicket",
                    t.statut,
                    t."datePourCalcule"::text,
                    t."scanneDate",
                    t."dateDeCreation"::text,
                    t."typeVoyage"
                FROM "Tickets" t
                WHERE t."idUtilisateur" = :idUtilisateur
                ORDER BY t."dateDeCreation" DESC NULLS LAST
                LIMIT :limit OFFSET :offset',
                ['idUtilisateur' => $idUtilisateur, 'limit' => $limit, 'offset' => $offset]
            );

            return response()->json(['success' => true, 'tickets' => $tickets, 'total' => $total], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * Equivalent de graphiques.php.
     * POST JSON. type=jour/moisAnnee/annee + gare obligatoires. Lecture seule.
     */
    public function graphiques(Request $request): JsonResponse
    {
        $admin = app(ResolveurAdminService::class)->resoudreAdmin($request);
        if (! $admin) {
            return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
        }

        try {
            $data = json_decode($request->getContent(), true);
            $type = $data['type'] ?? '';
            $gare = $admin->role === 'superadmin' ? ($data['gare'] ?? null) : $admin->gare;

            if (! $gare) {
                return response()->json(['success' => false, 'message' => 'Paramètre manquant : gare'], 200);
            }

            if ($type === 'jour') {
                $sql = 'SELECT t.* FROM "Tickets" t
                        JOIN "Departs" d ON t."documentId" = d."documentId"
                        WHERE d."dateDeDepart" = :valeur
                        AND t.depart = :gare';
                $valeur = $data['date'] ?? null;
            } elseif ($type === 'moisAnnee') {
                $sql = 'SELECT t.* FROM "Tickets" t
                        JOIN "Departs" d ON t."documentId" = d."documentId"
                        WHERE d."moisAnnee" = :valeur
                        AND t.depart = :gare';
                $valeur = $data['moisAnnee'] ?? null;
            } elseif ($type === 'annee') {
                $sql = 'SELECT t.* FROM "Tickets" t
                        JOIN "Departs" d ON t."documentId" = d."documentId"
                        WHERE d.annee = :valeur
                        AND t.depart = :gare';
                $valeur = $data['annee'] ?? null;
            } else {
                return response()->json(['success' => false, 'message' => 'Type non reconnu'], 200);
            }

            $tickets = DB::select($sql, ['valeur' => $valeur, 'gare' => $gare]);

            return response()->json(['success' => true, 'tickets' => $tickets], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * synthese_gare.php (nouvel endpoint, pas une migration PHP). POST JSON.
     * gare+date ("YYYY-MM-DD") obligatoires. Lecture seule.
     *
     * Date de reference = date de VOYAGE (Tickets.datePourCalcule, type date
     * natif), pas Departs.dateDeDepart (varchar libre en francais,
     * ex. "samedi_9_mai_2026" -- non exploitable pour un filtre fiable,
     * verifie en amont). "departsDuJour" ne peut donc lister que les
     * departs ayant deja au moins un Ticket valide pour cette date (jointure
     * Departs/Tickets sur documentId) : un depart programme sans aucune
     * vente ce jour-la n'apparaitra pas dans la liste. "tauxEmbarquement"
     * est un pourcentage (0-100), pas un ratio (0-1).
     */
    public function syntheseGare(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            $admin = app(ResolveurAdminService::class)->resoudreAdmin($request);
            if (! $admin) {
                return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
            }

            if (! isset($data['date'])) {
                return response()->json(['success' => false, 'message' => 'Paramètres manquants'], 200);
            }

            // Admin standard : gare imposee par le token, le payload est
            // ignore. Superadmin : gare du payload si fournie, sinon null
            // = toutes gares (filtre depart omis plus bas).
            $gare = $admin->role === 'superadmin' ? ($data['gare'] ?? null) : $admin->gare;
            $date = (new \DateTime($data['date']))->format('Y-m-d');
            $debutSemaine = (new \DateTime($data['date']))->modify('-6 days')->format('Y-m-d');
            $debutMois = (new \DateTime($data['date']))->modify('-29 days')->format('Y-m-d');

            $filtreGare = $gare !== null ? 'AND depart = :gare' : '';
            $filtreGareD = $gare !== null ? 'AND d.depart = :gare' : '';
            $bindGare = $gare !== null ? ['gare' => $gare] : [];

            $bandeauRow = DB::selectOne(
                'SELECT
                    COUNT(*) AS vendus,
                    COALESCE(SUM("prixDuTicket"), 0) AS recettes,
                    COUNT(*) FILTER (WHERE "etatScanne" = \'scanné\') AS scannes
                 FROM "Tickets"
                 WHERE statut = \'valide\'
                   '.$filtreGare.'
                   AND "datePourCalcule" = :date',
                array_merge($bindGare, ['date' => $date])
            );

            $vendus = (int) $bandeauRow->vendus;
            $scannes = (int) $bandeauRow->scannes;
            $tauxEmbarquement = $vendus > 0 ? round($scannes / $vendus * 100, 1) : 0;

            $acheteursJour = DB::selectOne(
                'SELECT COUNT(DISTINCT "idUtilisateur") AS n FROM "Tickets"
                 WHERE statut = \'valide\' '.$filtreGare.' AND "datePourCalcule" = :date',
                array_merge($bindGare, ['date' => $date])
            );
            $acheteursSemaine = DB::selectOne(
                'SELECT COUNT(DISTINCT "idUtilisateur") AS n FROM "Tickets"
                 WHERE statut = \'valide\' '.$filtreGare.' AND "datePourCalcule" BETWEEN :debut AND :fin',
                array_merge($bindGare, ['debut' => $debutSemaine, 'fin' => $date])
            );
            $acheteursMois = DB::selectOne(
                'SELECT COUNT(DISTINCT "idUtilisateur") AS n FROM "Tickets"
                 WHERE statut = \'valide\' '.$filtreGare.' AND "datePourCalcule" BETWEEN :debut AND :fin',
                array_merge($bindGare, ['debut' => $debutMois, 'fin' => $date])
            );

            $departsRows = DB::select(
                'SELECT d."documentId", d."heureDeDepart", d.destination, d."typeVoyage",
                        COUNT(*) AS vendus,
                        COUNT(*) FILTER (WHERE t."etatScanne" = \'scanné\') AS embarques
                 FROM "Departs" d
                 JOIN "Tickets" t ON t."documentId" = d."documentId"
                 WHERE t.statut = \'valide\'
                   '.$filtreGareD.'
                   AND t."datePourCalcule" = :date
                 GROUP BY d."documentId", d."heureDeDepart", d.destination, d."typeVoyage"
                 ORDER BY d."heureDeDepart" ASC',
                array_merge($bindGare, ['date' => $date])
            );

            $prochainsDeparts = array_map(fn ($d) => [
                'heureDeDepart' => $d->heureDeDepart,
                'destination' => $d->destination,
                'typeVoyage' => $d->typeVoyage,
                'documentId' => $d->documentId,
                'vendus' => (int) $d->vendus,
                'embarques' => (int) $d->embarques,
            ], $departsRows);

            return response()->json([
                'success' => true,
                'bandeau' => [
                    'vendus' => $vendus,
                    'recettes' => (int) $bandeauRow->recettes,
                    'scannes' => $scannes,
                    'tauxEmbarquement' => $tauxEmbarquement,
                ],
                'acheteurs' => [
                    'jour' => (int) $acheteursJour->n,
                    'semaine' => (int) $acheteursSemaine->n,
                    'mois' => (int) $acheteursMois->n,
                ],
                'departsDuJour' => $prochainsDeparts,
            ], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * vue_par_depart.php (nouvel endpoint, pas une migration PHP). POST JSON.
     * gare+date ("YYYY-MM-DD") obligatoires. Lecture seule.
     *
     * Contrairement a synthese_gare.php (departsDuJour, INNER JOIN sur
     * Tickets), part de "Departs" (LEFT JOIN "Tickets") pour lister TOUS les
     * departs du jour, y compris ceux a 0 vente -- possible depuis l'ajout
     * de Departs.dateVoyage (date native, remplie/indexee). Le filtre
     * statut='valide' est dans le ON du LEFT JOIN, pas dans le WHERE, pour
     * ne pas reperdre les departs sans ticket.
     *
     * Capacite lue depuis "Parametres" (cle capacite_standard/capacite_vip),
     * pas codee en dur. Un typeVoyage inconnu (ni standard ni vip) donne
     * capacite=NULL et restantes=NULL plutot que de planter.
     * "surReservation" signale les cas vendus > capacite au lieu de les
     * masquer (restantes plafonne alors a 0).
     */
    public function vueParDepart(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            $admin = app(ResolveurAdminService::class)->resoudreAdmin($request);
            if (! $admin) {
                return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
            }

            if (! isset($data['date'])) {
                return response()->json(['success' => false, 'message' => 'Paramètres manquants'], 200);
            }

            $gare = $admin->role === 'superadmin' ? ($data['gare'] ?? null) : $admin->gare;
            $date = (new \DateTime($data['date']))->format('Y-m-d');

            $capaciteRows = DB::select(
                'SELECT cle, valeur FROM "Parametres" WHERE cle IN (\'capacite_standard\', \'capacite_vip\')'
            );
            $capacites = [];
            foreach ($capaciteRows as $row) {
                $capacites[$row->cle === 'capacite_standard' ? 'standard' : 'vip'] = (int) $row->valeur;
            }

            $filtreGareD = $gare !== null ? 'AND d.depart = :gare' : '';
            $bindGare = $gare !== null ? ['gare' => $gare] : [];

            $departsRows = DB::select(
                'SELECT d."documentId", d."heureDeDepart", d.destination, d."typeVoyage",
                        COUNT(t.id) AS vendus,
                        COUNT(t.id) FILTER (WHERE t."etatScanne" = \'scanné\') AS embarques
                 FROM "Departs" d
                 LEFT JOIN "Tickets" t
                     ON t."documentId" = d."documentId" AND t.statut = \'valide\'
                 WHERE d."dateVoyage" = :date
                   '.$filtreGareD.'
                   AND NOT ( (d."placesChoisies" IS NULL OR d."placesChoisies" = \'[]\')
                             AND NOT EXISTS (SELECT 1 FROM "Tickets" tx
                                             WHERE tx."documentId" = d."documentId") )
                 GROUP BY d."documentId", d."heureDeDepart", d.destination, d."typeVoyage"
                 ORDER BY d."heureDeDepart" ASC',
                array_merge($bindGare, ['date' => $date])
            );

            $departs = array_map(function ($d) use ($capacites) {
                $vendus = (int) $d->vendus;
                $capacite = $capacites[$d->typeVoyage] ?? null;
                $surReservation = $capacite !== null && $vendus > $capacite;
                $restantes = $capacite === null ? null : max(0, $capacite - $vendus);

                return [
                    'documentId' => $d->documentId,
                    'heureDeDepart' => $d->heureDeDepart,
                    'destination' => $d->destination,
                    'typeVoyage' => $d->typeVoyage,
                    'vendus' => $vendus,
                    'capacite' => $capacite,
                    'restantes' => $restantes,
                    'embarques' => (int) $d->embarques,
                    'surReservation' => $surReservation,
                ];
            }, $departsRows);

            return response()->json([
                'success' => true,
                'date' => $date,
                'gare' => $gare,
                'departs' => $departs,
            ], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * tendances_gare.php (nouvel endpoint, pas une migration PHP). POST JSON.
     * gare+date ("YYYY-MM-DD", date de reference = fin de periode)
     * obligatoires. Lecture seule. statut='valide' partout, scope gare
     * obligatoire (cas superadmin "toutes gares" pas encore gere).
     *
     * "heure" est incoherent en base (formats "HH:MM" et "HH:MM:SS"
     * coexistent, deja verifie) : toujours harmonise via
     * substring("heure" from 1 for 5) avant tout GROUP BY, jamais groupe
     * sur la colonne brute.
     *
     * Fenetre "actifs" lue depuis "Parametres" (cle actifs_fenetre_mois),
     * pas codee en dur ; compte des acheteurs distincts (idUtilisateur),
     * pas des tokens (un utilisateur peut avoir plusieurs tokens, deja
     * verifie).
     *
     * "nbJours" optionnel dans le payload : whitelist stricte {7, 30, 90},
     * toute autre valeur ou absence retombe sur 30 (retrocompatible, jamais
     * d'erreur). Pilote courbeParJour/comparaison/repartitions ; la fenetre
     * "actifs" (en mois, via Parametres) est independante et n'est pas
     * affectee par ce parametre.
     */
    public function tendancesGare(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            $admin = app(ResolveurAdminService::class)->resoudreAdmin($request);
            if (! $admin) {
                return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
            }

            if (! isset($data['date'])) {
                return response()->json(['success' => false, 'message' => 'Paramètres manquants'], 200);
            }

            $gare = $admin->role === 'superadmin' ? ($data['gare'] ?? null) : $admin->gare;
            $date = (new \DateTime($data['date']))->format('Y-m-d');

            // Fenetre configurable, whitelist stricte -- toute valeur hors
            // {7, 30, 90} (ou absente) retombe sur 30 sans jamais d'erreur.
            $nbJours = 30;
            if (isset($data['nbJours']) && in_array((int) $data['nbJours'], [7, 30, 90], true)) {
                $nbJours = (int) $data['nbJours'];
            }

            $courantDebut = (new \DateTime($date))->modify('-'.($nbJours - 1).' days')->format('Y-m-d');
            $courantFin = $date;
            $precedentDebut = (new \DateTime($date))->modify('-'.(2 * $nbJours - 1).' days')->format('Y-m-d');
            $precedentFin = (new \DateTime($date))->modify('-'.$nbJours.' days')->format('Y-m-d');

            $filtreGare = $gare !== null ? 'AND depart = :gare' : '';
            $filtreGareT = $gare !== null ? 'AND t.depart = :gare' : '';
            $bindGare = $gare !== null ? ['gare' => $gare] : [];

            // A) Courbe par jour, nbJours glissants, serie pleine (jours a
            // 0 inclus) via generate_series en LEFT JOIN.
            $courbeRows = DB::select(
                'SELECT gs.jour::date AS jour,
                        COUNT(t.id) AS vendus,
                        COALESCE(SUM(t."prixDuTicket"), 0) AS recettes,
                        COUNT(t.id) FILTER (WHERE t."etatScanne" = \'scanné\') AS embarques
                 FROM generate_series(:debut::date, :fin::date, INTERVAL \'1 day\') AS gs(jour)
                 LEFT JOIN "Tickets" t
                     ON t."datePourCalcule" = gs.jour::date AND t.statut = \'valide\' '.$filtreGareT.'
                 GROUP BY gs.jour
                 ORDER BY gs.jour',
                array_merge($bindGare, ['debut' => $courantDebut, 'fin' => $courantFin])
            );
            $courbeParJour = array_map(fn ($r) => [
                'jour' => $r->jour,
                'vendus' => (int) $r->vendus,
                'recettes' => (int) $r->recettes,
                'embarques' => (int) $r->embarques,
            ], $courbeRows);

            // B) Comparaison periode courante vs precedente.
            $sqlPeriode = 'SELECT COUNT(*) AS vendus, COALESCE(SUM("prixDuTicket"), 0) AS recettes,
                                   COUNT(*) FILTER (WHERE "etatScanne" = \'scanné\') AS embarques
                            FROM "Tickets"
                            WHERE statut = \'valide\' '.$filtreGare.'
                              AND "datePourCalcule" BETWEEN :debut AND :fin';

            $courantRow = DB::selectOne($sqlPeriode, array_merge($bindGare, ['debut' => $courantDebut, 'fin' => $courantFin]));
            $precedentRow = DB::selectOne($sqlPeriode, array_merge($bindGare, ['debut' => $precedentDebut, 'fin' => $precedentFin]));

            $courant = [
                'vendus' => (int) $courantRow->vendus,
                'recettes' => (int) $courantRow->recettes,
                'embarques' => (int) $courantRow->embarques,
            ];
            $precedent = [
                'vendus' => (int) $precedentRow->vendus,
                'recettes' => (int) $precedentRow->recettes,
                'embarques' => (int) $precedentRow->embarques,
            ];

            $variationVendusPct = $precedent['vendus'] > 0
                ? round((($courant['vendus'] - $precedent['vendus']) / $precedent['vendus']) * 100, 1)
                : null;
            $variationRecettesPct = $precedent['recettes'] > 0
                ? round((($courant['recettes'] - $precedent['recettes']) / $precedent['recettes']) * 100, 1)
                : null;

            // C) Repartitions sur la periode courante.
            $parDestinationRows = DB::select(
                'SELECT destination, COUNT(*) AS vendus, COALESCE(SUM("prixDuTicket"), 0) AS recettes
                 FROM "Tickets"
                 WHERE statut = \'valide\' '.$filtreGare.' AND "datePourCalcule" BETWEEN :debut AND :fin
                 GROUP BY destination ORDER BY vendus DESC',
                array_merge($bindGare, ['debut' => $courantDebut, 'fin' => $courantFin])
            );
            $parTypeRows = DB::select(
                'SELECT "typeVoyage", COUNT(*) AS vendus, COALESCE(SUM("prixDuTicket"), 0) AS recettes
                 FROM "Tickets"
                 WHERE statut = \'valide\' '.$filtreGare.' AND "datePourCalcule" BETWEEN :debut AND :fin
                 GROUP BY "typeVoyage" ORDER BY vendus DESC',
                array_merge($bindGare, ['debut' => $courantDebut, 'fin' => $courantFin])
            );
            $parHeureRows = DB::select(
                'SELECT substring("heure" from 1 for 5) AS heure, COUNT(*) AS vendus
                 FROM "Tickets"
                 WHERE statut = \'valide\' '.$filtreGare.' AND "datePourCalcule" BETWEEN :debut AND :fin
                 GROUP BY substring("heure" from 1 for 5) ORDER BY heure ASC',
                array_merge($bindGare, ['debut' => $courantDebut, 'fin' => $courantFin])
            );
            $parDestinationTypeRows = DB::select(
                'SELECT destination,
                        CASE WHEN "typeVoyage" = \'vip\' THEN \'vip\' ELSE \'standard\' END AS "typeVoyage",
                        COUNT(*) AS vendus, COALESCE(SUM("prixDuTicket"), 0) AS recettes
                 FROM "Tickets"
                 WHERE statut = \'valide\' '.$filtreGare.' AND "datePourCalcule" BETWEEN :debut AND :fin
                 GROUP BY destination, CASE WHEN "typeVoyage" = \'vip\' THEN \'vip\' ELSE \'standard\' END
                 ORDER BY destination, "typeVoyage"',
                array_merge($bindGare, ['debut' => $courantDebut, 'fin' => $courantFin])
            );

            // D) Clients actifs : fenetre configurable (Parametres), pas
            // codee en dur, defaut 3 mois si la cle est absente.
            $fenetreRow = DB::selectOne('SELECT valeur FROM "Parametres" WHERE cle = :cle', ['cle' => 'actifs_fenetre_mois']);
            $fenetreMois = $fenetreRow ? (int) $fenetreRow->valeur : 3;
            $actifsDebut = (new \DateTime($date))->modify("-{$fenetreMois} months")->format('Y-m-d');

            $actifsRow = DB::selectOne(
                'SELECT COUNT(DISTINCT "idUtilisateur") AS n
                 FROM "Tickets"
                 WHERE statut = \'valide\' '.$filtreGare.' AND "datePourCalcule" BETWEEN :debut AND :fin',
                array_merge($bindGare, ['debut' => $actifsDebut, 'fin' => $date])
            );

            return response()->json([
                'success' => true,
                'gare' => $gare,
                'date' => $date,
                'nbJours' => $nbJours,
                'courbeParJour' => $courbeParJour,
                'comparaison' => [
                    'courant' => $courant,
                    'precedent' => $precedent,
                    'variationVendusPct' => $variationVendusPct,
                    'variationRecettesPct' => $variationRecettesPct,
                ],
                'repartitions' => [
                    'parDestination' => array_map(fn ($r) => [
                        'destination' => $r->destination,
                        'vendus' => (int) $r->vendus,
                        'recettes' => (int) $r->recettes,
                    ], $parDestinationRows),
                    'parType' => array_map(fn ($r) => [
                        'typeVoyage' => $r->typeVoyage,
                        'vendus' => (int) $r->vendus,
                        'recettes' => (int) $r->recettes,
                    ], $parTypeRows),
                    'parHeure' => array_map(fn ($r) => [
                        'heure' => $r->heure,
                        'vendus' => (int) $r->vendus,
                    ], $parHeureRows),
                    'parDestinationType' => array_map(fn ($r) => [
                        'destination' => $r->destination,
                        'typeVoyage' => $r->typeVoyage,
                        'vendus' => (int) $r->vendus,
                        'recettes' => (int) $r->recettes,
                    ], $parDestinationTypeRows),
                ],
                'actifs' => [
                    'fenetreMois' => $fenetreMois,
                    'nombre' => (int) $actifsRow->n,
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * synthese_toutes_gares.php (nouvel endpoint, pas une migration PHP).
     * POST { "date": "YYYY-MM-DD" }. Reserve superadmin : un admin de gare
     * normal (role='admin') est explicitement refuse, meme si son token est
     * valide -- ce n'est pas une simple absence de filtre gare, c'est un
     * controle d'acces distinct de resoudreAdmin().
     *
     * Chiffres du jour ventiles par gare (GROUP BY depart), pour le tableau
     * comparatif superadmin. Meme source que synthese_gare (statut='valide',
     * datePourCalcule = date de voyage), pour rester coherent avec le
     * bandeau du jour existant.
     */
    public function syntheseToutesGares(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            $admin = app(ResolveurAdminService::class)->resoudreAdmin($request);
            if (! $admin) {
                return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
            }

            if ($admin->role !== 'superadmin') {
                return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
            }

            if (! isset($data['date'])) {
                return response()->json(['success' => false, 'message' => 'Paramètres manquants'], 200);
            }

            $date = (new \DateTime($data['date']))->format('Y-m-d');

            $rows = DB::select(
                'SELECT depart,
                        COUNT(*) AS vendus,
                        COALESCE(SUM("prixDuTicket"), 0) AS recettes,
                        COUNT(*) FILTER (WHERE "etatScanne" = \'scanné\') AS scannes
                 FROM "Tickets"
                 WHERE statut = \'valide\' AND "datePourCalcule" = :date
                 GROUP BY depart
                 ORDER BY vendus DESC',
                ['date' => $date]
            );

            $totalVendus = 0;
            $totalRecettes = 0;
            $totalScannes = 0;

            $gares = array_map(function ($r) use (&$totalVendus, &$totalRecettes, &$totalScannes) {
                $vendus = (int) $r->vendus;
                $recettes = (int) $r->recettes;
                $scannes = (int) $r->scannes;

                $totalVendus += $vendus;
                $totalRecettes += $recettes;
                $totalScannes += $scannes;

                return [
                    'gare' => $r->depart,
                    'vendus' => $vendus,
                    'recettes' => $recettes,
                    'scannes' => $scannes,
                    'tauxEmbarquement' => $vendus > 0 ? round($scannes / $vendus * 100, 1) : 0,
                ];
            }, $rows);

            $totaux = [
                'vendus' => $totalVendus,
                'recettes' => $totalRecettes,
                'scannes' => $totalScannes,
                'tauxEmbarquement' => $totalVendus > 0 ? round($totalScannes / $totalVendus * 100, 1) : 0,
            ];

            return response()->json([
                'success' => true,
                'date' => $date,
                'gares' => $gares,
                'totaux' => $totaux,
            ], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * clients_actifs.php (nouvel endpoint, pas une migration PHP). POST JSON.
     * { "date": "YYYY-MM-DD" } obligatoire. Meme definition "clients actifs"
     * que tendancesGare : fenetre configurable via Parametres.actifs_fenetre_mois
     * (defaut 3 mois), COUNT(DISTINCT "idUtilisateur"), statut='valide',
     * "datePourCalcule" entre date-fenetre et date.
     *
     * Superadmin : "total" toutes gares confondues + "parGare" pour CHAQUE
     * ligne de la table "Gares" (0 si aucun client actif sur cette gare).
     * Admin standard : "total" et "parGare" limites a sa propre gare (une
     * seule ligne, identique au total).
     *
     * "total" n'est PAS la somme de "parGare" pour un superadmin : un meme
     * client peut avoir voyage depuis plusieurs gares sur la fenetre, il
     * n'est compte qu'une fois dans "total" (COUNT DISTINCT global) mais
     * peut apparaitre dans plusieurs lignes de "parGare". Ecart normal.
     */
    public function clientsActifs(Request $request): JsonResponse
    {
        $admin = app(ResolveurAdminService::class)->resoudreAdmin($request);
        if (! $admin) {
            return response()->json(['success' => false, 'message' => 'Accès non autorisé'], 200);
        }

        try {
            $data = json_decode($request->getContent(), true);

            if (! isset($data['date'])) {
                return response()->json(['success' => false, 'message' => 'Paramètres manquants'], 200);
            }

            $date = (new \DateTime($data['date']))->format('Y-m-d');

            $fenetreRow = DB::selectOne('SELECT valeur FROM "Parametres" WHERE cle = :cle', ['cle' => 'actifs_fenetre_mois']);
            $fenetreMois = $fenetreRow ? (int) $fenetreRow->valeur : 3;
            $debut = (new \DateTime($date))->modify("-{$fenetreMois} months")->format('Y-m-d');

            $estSuperadmin = $admin->role === 'superadmin';
            $filtreGare = $estSuperadmin ? '' : 'AND depart = :gare';
            $bindGare = $estSuperadmin ? [] : ['gare' => $admin->gare];

            $totalRow = DB::selectOne(
                'SELECT COUNT(DISTINCT "idUtilisateur") AS n
                 FROM "Tickets"
                 WHERE statut = \'valide\' '.$filtreGare.' AND "datePourCalcule" BETWEEN :debut AND :fin',
                array_merge($bindGare, ['debut' => $debut, 'fin' => $date])
            );

            if ($estSuperadmin) {
                $garesRows = DB::select('SELECT gare FROM "Gares" ORDER BY gare');

                $parGareRows = DB::select(
                    'SELECT depart AS gare, COUNT(DISTINCT "idUtilisateur") AS n
                     FROM "Tickets"
                     WHERE statut = \'valide\' AND "datePourCalcule" BETWEEN :debut AND :fin
                     GROUP BY depart',
                    ['debut' => $debut, 'fin' => $date]
                );

                $map = [];
                foreach ($parGareRows as $r) {
                    $map[$r->gare] = (int) $r->n;
                }

                $parGare = [];
                foreach ($garesRows as $g) {
                    $parGare[] = [
                        'gare' => $g->gare,
                        'nombre' => $map[$g->gare] ?? 0,
                    ];
                }
            } else {
                $parGare = [[
                    'gare' => $admin->gare,
                    'nombre' => (int) $totalRow->n,
                ]];
            }

            usort($parGare, fn ($a, $b) => $b['nombre'] <=> $a['nombre']);

            return response()->json([
                'success' => true,
                'date' => $date,
                'fenetreMois' => $fenetreMois,
                'total' => (int) $totalRow->n,
                'parGare' => $parGare,
            ], 200);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erreur : '.$e->getMessage()], 200);
        }
    }

    /**
     * Notifie mvst-socket (brique 1, route POST /emit-synthese deja en
     * prod) qu'une vente ou un scan vient de reussir pour cette gare, pour
     * diffusion temps reel 'synthese_maj' a la room gare_<gare>.
     *
     * Best-effort strict : ne doit JAMAIS faire echouer le scan/vente qui
     * vient de reussir. Timeout court (2s), toute erreur (socket down,
     * timeout, DNS...) est avalee silencieusement -- meme patron que
     * DiversController::datesDisponiblesSauvegarder (@file_get_contents),
     * adapte en POST JSON via stream_context_create au lieu d'un GET.
     */
    private function notifierSynthese(?string $gare): void
    {
        if (empty($gare)) {
            return;
        }

        try {
            $contexte = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\nX-Internal-Secret: ".env('INTERNAL_SOCKET_SECRET')."\r\n",
                    'content' => json_encode(['gare' => $gare]),
                    'timeout' => 2,
                ],
            ]);

            @file_get_contents('http://socket-mvst:3000/emit-synthese', false, $contexte);
        } catch (\Throwable $e) {
            // Best-effort : le temps reel est perdu ce coup-ci, le scan/vente reste valide.
        }
    }

    /**
     * Alerte affluence best-effort : si cette vente vient de faire franchir le seuil
     * "10 places restantes" pour ce car, notifie les admins (superadmin + gare) via
     * le socket. UNE SEULE alerte par car (table AlertesAffluence, documentId unique).
     * N'echoue JAMAIS la vente : tout est encapsule, erreurs avalees.
     */
    private function verifierAlerteAffluence(string $documentId, string $type, ?string $depart, ?string $destination, ?string $heure, ?string $date, int $nbVendusAvant): void
    {
        try {
            // Seuil vendable selon le type (memes cles Parametres que resoudreCar/listerCars).
            $cap = $this->lireParametreEntier($type === 'vip' ? 'capacite_vip' : 'capacite_standard', $type === 'vip' ? 50 : 70);
            $res = $this->lireParametreEntier($type === 'vip' ? 'places_reservees_vip' : 'places_reservees_standard', $type === 'vip' ? 4 : 5);
            $seuil = $cap - $res;
            $palier = $seuil - 10;

            if ($palier < 0) {
                return; // seuil trop petit, pas d'alerte pertinente
            }

            // Vendus APRES cette vente.
            $row = DB::selectOne(
                'SELECT COUNT(*) AS n FROM "Tickets" WHERE "documentId" = :d AND statut = :s AND "typeVoyage" = :t',
                ['d' => $documentId, 's' => 'valide', 't' => $type]
            );
            $nbVendusApres = (int) ($row->n ?? 0);

            // Ne se declenche qu'au FRANCHISSEMENT : avant < palier, apres >= palier.
            if (! ($nbVendusAvant < $palier && $nbVendusApres >= $palier)) {
                return;
            }

            // Anti-spam definitif : une ligne par documentId. Si deja present, on n'alerte pas.
            // L'index UNIQUE sur documentId gere aussi la concurrence (2 ventes simultanees).
            $insere = DB::insert(
                'INSERT INTO "AlertesAffluence" ("documentId", type, depart, heure, vendus, seuil)
                 VALUES (:d, :t, :dep, :h, :v, :s)
                 ON CONFLICT ("documentId") DO NOTHING',
                ['d' => $documentId, 't' => $type, 'dep' => $depart, 'h' => $heure, 'v' => $nbVendusApres, 's' => $seuil]
            );

            // Si le flag existait deja (autre process a alerte), ON CONFLICT DO NOTHING -> on s'arrete.
            $flag = DB::selectOne('SELECT vendus FROM "AlertesAffluence" WHERE "documentId" = :d', ['d' => $documentId]);
            if (! $flag || (int) $flag->vendus !== $nbVendusApres) {
                // Le flag en base ne correspond pas a notre vente : une autre requete a pose l'alerte. On n'envoie pas.
                return;
            }

            // Numero de car deduit du documentId (suffixe _std_carN / _vip_carN, sinon car 1).
            $numeroCar = 1;
            if (preg_match('/_car(\d+)$/', $documentId, $m)) {
                $numeroCar = (int) $m[1];
            }

            // Libelle ligne : cherche dans Lignes, sinon "depart destination".
            $ligneRow = DB::selectOne(
                'SELECT ligne FROM "Lignes" WHERE depart = :dep AND destination = :dest AND type = :t LIMIT 1',
                ['dep' => $depart, 'dest' => $destination, 't' => $type]
            );
            $ligne = $ligneRow->ligne ?? trim(($depart ?? '').' '.($destination ?? ''));

            // Appel best-effort au socket (timeout court, erreurs avalees).
            $payload = json_encode([
                'depart' => $depart,
                'destination' => $destination,
                'ligne' => $ligne,
                'heure' => $heure,
                'date' => $date,
                'type' => $type,
                'numeroCar' => $numeroCar,
                'vendus' => $nbVendusApres,
                'seuil' => $seuil,
            ]);

            $ch = curl_init('http://socket-mvst:3000/alerte-affluence/notifier');
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'X-Internal-Secret: '.env('INTERNAL_SOCKET_SECRET')]);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 2);
            curl_exec($ch);
            curl_close($ch);
        } catch (\Throwable $e) {
            // Best-effort strict : on avale tout, la vente reste valide.
            \Log::warning('Alerte affluence non envoyee : '.$e->getMessage());
        }
    }

    /**
     * Lit un entier depuis Parametres avec repli.
     */
    private function lireParametreEntier(string $cle, int $repli): int
    {
        $row = DB::selectOne('SELECT valeur FROM "Parametres" WHERE cle = :cle', ['cle' => $cle]);
        if (! $row || ! is_numeric($row->valeur)) {
            return $repli;
        }
        return (int) $row->valeur;
    }
}
