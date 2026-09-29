<?php
namespace Ouinpo\Suite\Modules\TicketSimulator;
defined('ABSPATH') || exit;
use Ouinpo\Suite\Core\AiSettings;

/** Single production bridge. Test doubles replace the provider class, never product replies. */
final class TicketAi
{
    public static function request(string $purpose, string $prompt, array $data): array
    {
        if ($purpose !== 'correction') { throw new \DomainException('L’IA PataDesk est réservée à l’évaluation du travail.'); }
        $usage = 'pedagogical_suggestions';
        if (!AiSettings::enabled_for_usage($usage)) { throw new \DomainException('IA désactivée sur le site. Votre saisie est conservée ; réessayez après activation.'); }
        $json = wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > 180000) { throw new \DomainException('Dossier trop volumineux pour une analyse complète. Aucune correction générée.'); }
        $quota = AiSettings::consumeUserRateLimit('ticket_' . $purpose, get_current_user_id(), AiSettings::quota('ouinpo_ai_student_per_minute'), AiSettings::quota('ouinpo_ai_student_per_day'));
        if (is_wp_error($quota)) { throw new \DomainException('Quota IA atteint. Votre saisie est conservée ; réessayez plus tard.'); }
        try {
            if (!class_exists('\\OuInPo\\SegFault\\OpenAI')) {
                $base = defined('OUINPO_SUITE_DIR') ? OUINPO_SUITE_DIR : dirname(__DIR__, 3) . '/';
                require_once $base . 'src/Modules/SegFault/plugin/includes/Albert.php';
                require_once $base . 'src/Modules/SegFault/plugin/includes/OpenAI.php';
            }
            $messages = [['role'=>'system','content'=>$prompt]];
            $messages[] = ['role'=>'user','content'=>$json];
            $raw = \OuInPo\SegFault\OpenAI::respond($messages, ['temperature'=>0.1,'max_tokens'=>7000,'response_format'=>['type'=>'json_object'],'albert_purpose'=>'chat']);
            $parsed = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($parsed) || array_is_list($parsed)) { throw new \UnexpectedValueException(); }
            return $parsed;
        } catch (\Throwable $e) {
            throw new \DomainException('IA indisponible ou réponse inexploitable. Aucun succès enregistré. Votre saisie est conservée ; réessayez.');
        }
    }
}
