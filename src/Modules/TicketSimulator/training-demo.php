<?php
defined('ABSPATH') || exit;
return json_decode(<<<'SCENARIO_JSON'
{
  "format_version": 1,
  "training_version": 4,
  "title": "SPOPI — S1-02 — Construire un ticket exploitable",
  "description": "Recueillir les faits, reformuler, qualifier et identifier les informations manquantes. Aucune résolution attendue.",
  "completion_status": "qualified",
  "priority_policy": "Matrice pédagogique SPOPI S1-03 v3. Colonnes urgence Faible / Moyenne / Forte. Impact Fort : P2 / P2 / P1 ; Moyen : P3 / P3 / P2 ; Faible : P3 / P3 / P2. P1 : traitement prioritaire et alerte du responsable ; P2 : traitement accéléré ; P3 : traitement planifié. Aucun délai contractuel ne découle de cette matrice.",
  "service_agreement": "Aucun délai contractuel chiffré fourni. Annoncer une prochaine étape et un point de suivi sans garantir une heure de résolution.",
  "users": [
    {
      "id": "user",
      "label": "Demandeur SPOPI",
      "service": "SPOPI"
    }
  ],
  "specialists": [
    {
      "id": "support",
      "label": "Octette — support applicatif DSIIR",
      "service": "Applicatif"
    },
    {
      "id": "manager",
      "label": "Gérard Ticket — responsable du support",
      "service": "DSIIR"
    },
    {
      "id": "access",
      "label": "Référent habilitations",
      "service": "Accès"
    }
  ],
  "resources": [],
  "tickets": [
    {
      "id": "Q01",
      "title": "Réservation de la salle 204",
      "description": "Bonjour, Sybille Post-it, assistante de direction. Je ne peux pas réserver la salle 204.",
      "requester_id": "user",
      "fields": {
        "nature": "",
        "category": "",
        "impact": "",
        "urgency": "",
        "priority": "",
        "priority_justification": "",
        "assignee": ""
      },
      "expected": {
        "nature": "incident"
      },
      "reference_facts": "Après sélection de la salle 204 dans le calendrier SPOPI, la page devient blanche. Le support a reproduit ce comportement.\nJe n’ai pas encore essayé les autres salles ni un autre navigateur. La cause n’est pas connue. Je peux vous aider à préciser les conditions.",
      "expected_solution": "Justifier avec les faits accessibles et identifier les inconnues. Aucune égalité de formulation exigée.",
      "qualification_required": [
        "nature",
        "impact",
        "urgency",
        "priority",
        "priority_justification"
      ],
      "trace_required": [
        "context",
        "information",
        "initial_response"
      ],
      "resources": [],
      "visible_resources": [],
      "guided": true,
      "transitions": {
        "new": [
          "accepted"
        ],
        "accepted": [
          "diagnosing",
          "waiting_user",
          "waiting_specialist",
          "escalated",
          "resolved"
        ],
        "diagnosing": [
          "waiting_user",
          "waiting_specialist",
          "escalated",
          "resolved"
        ],
        "waiting_user": [
          "diagnosing"
        ],
        "waiting_specialist": [
          "diagnosing"
        ],
        "escalated": [
          "diagnosing"
        ],
        "resolved": [
          "reopened",
          "closed"
        ],
        "reopened": [
          "diagnosing",
          "waiting_user",
          "waiting_specialist",
          "resolved"
        ],
        "closed": []
      },
      "resolution_requires": [],
      "resolution_tests": [],
      "actions": [
        {
          "id": "take",
          "type": "take",
          "label": "Prendre en charge",
          "states": [
            "new"
          ]
        },
        {
          "id": "symptom",
          "type": "question",
          "label": "Préciser le symptôme et les étapes",
          "result": "Après sélection de la salle 204 dans le calendrier SPOPI, la page devient blanche. Le support a reproduit ce comportement.",
          "requires": [
            "take"
          ],
          "states": [
            "accepted",
            "diagnosing",
            "reopened"
          ],
          "requires_message": true,
          "return_status": "diagnosing"
        },
        {
          "id": "scope",
          "type": "question",
          "label": "Préciser le périmètre et les inconnues",
          "result": "Je n’ai pas encore essayé les autres salles ni un autre navigateur. La cause n’est pas connue. Je peux vous aider à préciser les conditions.",
          "requires": [
            "take"
          ],
          "states": [
            "accepted",
            "diagnosing",
            "reopened"
          ],
          "requires_message": true,
          "return_status": "diagnosing"
        },
        {
          "id": "communicate",
          "type": "communication",
          "label": "Informer le demandeur",
          "states": [
            "accepted",
            "diagnosing",
            "reopened",
            "resolved"
          ],
          "requires": [
            "take"
          ],
          "requires_message": true,
          "repeatable": true,
          "result": "Votre message est reçu. Je reste disponible pour le prochain point de suivi."
        },
        {
          "id": "note",
          "type": "technical_note",
          "label": "Ajouter une note interne",
          "requires_message": true,
          "repeatable": true
        }
      ],
      "intake_mode": "from_request",
      "raw_request": "Bonjour, Sybille Post-it, assistante de direction. Je ne peux pas réserver la salle 204."
    }
  ],
  "correction_criteria": [
    {
      "id": "method",
      "title": "Démarche et exactitude",
      "applicable": true,
      "expected": "Distinguer symptôme et cause supposée ; questions ciblées sans redemander les faits connus. Justifier une priorité provisoire, sans inventer une échéance."
    },
    {
      "id": "evidence",
      "title": "Traces et limites des preuves",
      "applicable": true,
      "expected": "Distinguer observations fournies, manipulations déclarées et preuves effectivement disponibles. Ne pas transformer un clic en réalisation. Respecter la chronologie des informations révélées."
    },
    {
      "id": "communication",
      "title": "Communication et suivi",
      "applicable": true,
      "expected": "Messages utiles, exacts, adaptés au destinataire ; prochaine étape et suivi, sans cause ni délai inventés."
    }
  ]
}
SCENARIO_JSON
, true);
