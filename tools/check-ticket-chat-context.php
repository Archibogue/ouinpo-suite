<?php
declare(strict_types=1);
require __DIR__.'/check-ticket-simulator.php';

use Ouinpo\Suite\Modules\TicketSimulator\ChatContext;
use Ouinpo\Suite\Modules\TicketSimulator\StudentView;

$current = 11;
$wpdb->attempt['assessment'] = '';
$context = ChatContext::build(1, 'INC-0001');
check(str_contains($context, 'ticket_ouvert'), 'Owned scenario and selected ticket available to chat');
check(!str_contains($context, 'expected_solution') && !str_contains($context, 'teacher_id'), 'Chat excludes correction and account identifiers');
$current = 12;
rejects(fn()=>ChatContext::build(1, 'INC-0001'), 'Another student cannot attach an attempt');
$current = 0;
check(ChatContext::build(1, 'INC-0001') === '', 'Anonymous chat gets no attempt context');
$current = 11;
rejects(fn()=>ChatContext::build(1, 'UNKNOWN'), 'Unknown ticket cannot be attached');
$wpdb->attempt['assessment'] = json_encode(['state'=>'working','settings'=>['mode'=>'graded','hints'=>false]]);
check(!str_contains(ChatContext::build(1, 'INC-0001'), 'ticket_ouvert'), 'Disabled hints withhold contextual help');
$view = ['title'=>'Scénario courant','student_id'=>11,'teacher'=>['expected_solution'=>'PRIVATE'], 'tickets'=>[
    ['id'=>'one','title'=>'Ticket choisi','description'=>str_repeat('é',2000),'teacher'=>['expected_solution'=>'PRIVATE']],
    ['id'=>'two','title'=>'AUTRE_TICKET'],
]];
$context = ChatContext::format($view, 'one');
check(str_contains($context, 'Ticket choisi') && !str_contains($context,'AUTRE_TICKET'), 'Only selected ticket is sent');
check(!str_contains($context,'PRIVATE') && !str_contains($context,'student_id'), 'Explicit allowlist protects even teacher views');
check(str_contains($context, '[extrait]'), 'Long content is bounded');
echo "Chat context checks passed.\n";
