<?php
namespace Ouinpo\Suite\Modules\TicketSimulator;
defined('ABSPATH') || exit;

/** Scripted exchanges only; AI is reserved for assessment. */
final class TicketDialogue
{
    public const TYPES = ['question','specialist','transfer','escalate','reassign','communication'];
    public static function recipients(array $ticket, array $scenario): array
    {
        $out = [['id'=>'requester','label'=>'Demandeur']];
        $ids = array_column($ticket['ai_dialogue']['specialists'] ?? [], 'specialist_id');
        foreach ($ticket['actions'] as $a) { if (!empty($a['specialist_id'])) { $ids[] = $a['specialist_id']; } }
        foreach ($scenario['specialists'] as $s) { if (in_array($s['id'], $ids, true)) { $out[] = ['id'=>'specialist:'.$s['id'],'label'=>$s['label']]; } }
        return $out;
    }
    public static function conversational(array $ticket, string $id): bool
    {
        return in_array($id, ['__reply','__validate_requester'], true) || in_array(TicketScenario::index($ticket['actions'])[$id]['type'] ?? '', self::TYPES, true);
    }
    public static function validationOutcome(array $ticket, array $state): string
    {
        if (!Pedagogy::evidence($ticket, $state)) { return 'persists'; }
        if (isset($ticket['confirmation_requires'])) {
            if (array_diff($ticket['confirmation_requires'],$state['done'])) { return 'persists'; }
            $actions=TicketScenario::index($ticket['actions']);
            foreach ($ticket['confirmation_requires'] as $id) {
                if (($actions[$id]['type'] ?? '') === 'test' && ($state['tests'][$id]['outcome'] ?? '') !== 'success') { return 'persists'; }
            }
            return 'confirmed';
        }
        // Historical snapshots retain their factual outcome, never their prewritten replies.
        $replies = $ticket['requester_validation']['replies'] ?? [];
        return $replies[min((int)($state['requester_validation_count'] ?? 0), max(0,count($replies)-1))]['outcome'] ?? 'confirmed';
    }
    public static function confirmation(array $ticket, array $state): array
    {
        $replies = $ticket['requester_validation']['replies'] ?? [];
        if (isset($ticket['confirmation_requires'])) {
            $outcome = self::validationOutcome($ticket, $state);
            foreach ($replies as $reply) { if ($reply['outcome'] === $outcome) { return $reply; } }
        } elseif ($replies) {
            return $replies[min((int)($state['requester_validation_count'] ?? 0), count($replies)-1)];
        }
        throw new \DomainException('Confirmation scriptée absente. Le professeur doit préparer une nouvelle version ; votre travail est conservé.');
    }
    public static function action(int $id, string $ticketId, int $revision, array $input): void
    {
        (new AttemptRepository())->mutate($id, $ticketId, $revision, 'action', $input);
    }
    public static function send(int $id, string $ticketId, int $revision, string $recipient, string $message): void
    {
        $attempt = (new AttemptRepository())->get($id);
        PermissionService::require(PermissionService::edit($attempt));
        throw new \DomainException('Les échanges sont désormais scriptés. Actualisez la page, choisissez une action dans Échanges et actions, puis rédigez votre message.');
    }
}
