<?php
declare(strict_types=1);
define('ABSPATH', __DIR__);
require dirname(__DIR__) . '/src/Modules/Submissions/plugin/Online/Rules.php';
use Ouinpo\Online\Rules;
function sanitize_textarea_field($s) { return strip_tags($s); }
$count = 0;
function check($ok, $message) { global $count; if (!$ok) throw new RuntimeException($message); $count++; echo "OK $message\n"; }
function refused(callable $fn, int $status) { try { $fn(); } catch (RuntimeException $e) { check($e->getCode() === $status, $e->getMessage()); return; } throw new RuntimeException('Expected refusal'); }
function session(): array {
    return ['subject' => ['title' => 'Sujet', 'instructions' => 'Consignes', 'resources' => [], 'questions' => [
        ['id' => 'q1', 'type' => 'code', 'prompt' => 'Écrire', 'expected' => 'SECRET_ATTENDU', 'points' => 4, 'criteria' => [['id' => 10], ['id' => 20]]],
        ['id' => 'q2', 'type' => 'text', 'prompt' => 'Expliquer', 'expected' => 'SECRET_2', 'points' => 2, 'criteria' => []]]],
        'recipients' => [1, 2], 'copies' => [], 'published' => [], 'seb_keys' => ['SECRET_KEY'], 'opens' => 100, 'closes' => 1000,
        'duration' => 2, 'extra' => [1 => 1], 'mode' => 'home', 'opened' => true, 'tools' => 'Aucun'];
}
$s = session(); $lease = 'abcdefghijklmnop';
refused(function () use (&$s) { Rules::act($s, 3, 'start', [], 101); }, 403);
refused(function () use (&$s, $lease) { Rules::act($s, 1, 'start', ['lease' => $lease], 99); }, 403);
Rules::act($s, 1, 'start', ['lease' => $lease], 100);
check($s['copies'][1]['deadline'] === 280, 'Individual extra time');
$p = ['revision' => 0, 'lease' => $lease, 'request_id' => 'request-00000000001', 'answers' => ['q1' => "print('<script>')"]];
Rules::act($s, 1, 'save', $p, 110); $saved = $s;
Rules::act($s, 1, 'save', $p, 111); check($s === $saved, 'Exact replay has no duplicate mutation');
refused(function () use (&$s, $p) { $p['answers']['q1'] = 'changed'; Rules::act($s, 1, 'save', $p, 112); }, 409);
refused(function () use (&$s, $p) { $p['request_id'] = 'request-00000000002'; Rules::act($s, 1, 'save', $p, 112); }, 409);
$dto = Rules::view($s, 1, 112); $json = json_encode($dto);
check(!str_contains($json, 'SECRET') && !isset($dto['copies']) && !isset($dto['recipients']) && !isset($dto['copy']['lease']), 'Student whitelist omits all teacher/other-student data');
refused(fn() => Rules::view($s, 3, 112), 403);
$p['revision'] = 1; $p['request_id'] = 'request-00000000003';
Rules::act($s, 1, 'submit', $p, 120); $submitted = $s;
Rules::act($s, 1, 'submit', $p, 1200); check($submitted === $s, 'Submission replay after closing remains idempotent');
refused(function () use (&$s, $p) { $p['revision'] = 2; $p['request_id'] = 'request-00000000004'; Rules::act($s, 1, 'save', $p, 121); }, 409);
$s = session(); Rules::act($s, 1, 'start', ['lease' => $lease], 100); Rules::act($s, 1, 'save', ['revision' => 0, 'lease' => $lease, 'request_id' => 'request-00000000001', 'answers' => ['q1' => 'last accepted']], 110);
check(Rules::expire($s, 280) && $s['copies'][1]['answers']['q1'] === 'last accepted' && $s['copies'][1]['status'] === 'submitted', 'Worker closes at exact deadline with last accepted answer');
check(!Rules::expire($s, 281), 'Expiration idempotent');
$s = session(); $s['mode'] = 'exam'; $s['opened'] = false;
refused(function () use (&$s, $lease) { Rules::act($s, 1, 'start', ['lease' => $lease], 100); }, 403);
$s['opened'] = true; Rules::act($s, 1, 'start', ['lease' => $lease], 100);
refused(function () use (&$s, $p) { Rules::act($s, 1, 'save', $p, 230); }, 423);
Rules::act($s, 1, 'event', ['event' => 'visibility'], 120);
check($s['copies'][1]['status'] === 'working', 'Visibility never penalizes or submits');
$s['mode'] = 'home'; $before = $s; Rules::act($s, 1, 'event', ['event' => 'visibility'], 120);
check($s === $before, 'No visibility surveillance at home');
$key = str_repeat('a', 64); $url = 'https://school.test/?x=%2F&y=2'; $hash = hash('sha256', $url . $key);
check(Rules::seb($url, $hash, [$key]), 'SEB official URL + hexadecimal BEK hash');
check(!Rules::seb($url . '&z=1', $hash, [$key]) && !Rules::seb($url, '', [$key]) && !Rules::seb($url, $hash, [str_repeat('b',64)]), 'SEB missing header, wrong URL and wrong configuration rejected');
$s = session(); $grade = ['q1' => ['points' => 3, 'comment' => 'Bien', 'levels' => [10 => 'acquired', 20 => 'in_progress']], 'q2' => ['points' => 1, 'levels' => []]];
$g = Rules::grade($s['subject'], $grade);
check($g['total'] == 4 && $g['max'] == 6 && $g['competencies'][10] !== $g['competencies'][20], 'Independent BO levels, points counted once');
unset($grade['q1']['levels'][20]); refused(fn() => Rules::grade($s['subject'], $grade), 400);
$partial = Rules::grade($s['subject'], ['q2' => ['points' => 1]], true); check(!$partial['complete'], 'Question-by-question grading saves partial private correction');
echo "$count assertions passed.\n";
