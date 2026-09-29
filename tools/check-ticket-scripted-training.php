<?php
declare(strict_types=1);
namespace OuInPo\SegFault {
    final class OpenAI {
        public static int $calls=0;
        public static array $messages=[];
        public static string $answer='invalid';
        public static function respond(array $messages,array $options): string { self::$calls++;self::$messages=$messages;return self::$answer; }
    }
}
namespace {
require __DIR__.'/check-ticket-simulator.php';
use Ouinpo\Suite\Modules\TicketSimulator\{ScenarioValidator,ScenarioAttempt,SimulationEngine,TicketDialogue,TicketAi,AttemptRepository,StudentView,AttemptCorrection,Pedagogy};
use OuInPo\SegFault\OpenAI;
define('MINUTE_IN_SECONDS',60);define('DAY_IN_SECONDS',86400);define('HOUR_IN_SECONDS',3600);
$options=['ouinpo_ai_enabled'=>0,'ouinpo_ai_student_per_minute'=>1000,'ouinpo_ai_student_per_day'=>1000];$transients=[];
function get_option($key,$default=false){global $options;return $options[$key]??$default;}
function get_transient($key){global $transients;return $transients[$key]??false;}
function set_transient($key,$value,$ttl){global $transients;$transients[$key]=$value;}
function sanitize_key($key){return $key;}
function is_wp_error($value){return $value instanceof WP_Error;}
$all=[];$engine=new SimulationEngine();
foreach(glob(__DIR__.'/templates/patadesk/SPOPI-*-v4.json') as $file){
    $s=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
    check(ScenarioValidator::validate($s)===$s,basename($file).' validates');$all[basename($file)]=$s;
    foreach($s['tickets'] as $t){
        $state=ScenarioAttempt::initial($t);
        if(($t['intake_mode'] ?? '')==='from_request'){$state['intake']=['title'=>'Fiche initiale reformulée à compléter après les échanges.'];}
        [$state]=$engine->perform($t,$state,'take',[]);
        $remaining=array_filter($t['actions'],fn($a)=>in_array($a['type'],TicketDialogue::TYPES,true));
        // Traverse all scripted exchanges in prerequisite order, with AI globally disabled.
        for($round=0;$round<count($t['actions']);$round++){
            foreach($remaining as $key=>$action){
                if(!$engine->available($action,$state,$t))continue;
                [$state,$events]=$engine->perform($t,$state,$action['id'],['message'=>'Message rédigé par le technicien.','ai_reply'=>'FORGED_PROVIDER_REPLY']);
                if($state['pending']){[$state,$events]=$engine->perform($t,$state,'__reply',['ai_reply'=>'FORGED_PROVIDER_REPLY']);}
                check(str_contains(json_encode($events,JSON_UNESCAPED_UNICODE),$action['result']),$t['id'].' returns its authored reply');
                check(!str_contains(json_encode($events),'FORGED_PROVIDER_REPLY'),'Client cannot replace an authored reply');
                unset($remaining[$key]);
            }
        }
        check(!$remaining,$t['id'].' all dialogue branches are reachable');
        if($s['completion_status']!=='closed'){
            $state['fields']=array_merge($state['fields'],['nature'=>$t['expected']['nature'],'impact'=>'Moyen','urgency'=>'Faible','priority'=>'P3','priority_justification'=>'Justification à évaluer.']);
            $state['evidence']=array_fill_keys($t['trace_required'],'Trace à évaluer.');$state['exercise_completed']=true;
            check(!Pedagogy::traceMissing($s,$t,$state),'Scoped completion requires only the declared traces');
        }
    }
}
check(count($all)===23,'23 distinct curricular imports generated');
check(OpenAI::$calls===0,'All authored exchanges work without provider calls');
foreach($all as $scenarioName=>$closedScenario){
    if($closedScenario['completion_status']!=='closed')continue;
    foreach($closedScenario['tickets'] as $ct){
        $cs=ScenarioAttempt::initial($ct);
        $cs['fields']=array_merge($cs['fields'],['nature'=>'incident','impact'=>'Moyen','urgency'=>'Faible','priority'=>'P3','priority_justification'=>'Décision à apprécier.']);
        $cs['evidence']=array_fill_keys($ct['trace_required'],'Preuve à apprécier.');
        for($round=0;$round<4 && $cs['status']!=='closed';$round++){
            foreach($ct['actions'] as $ca){
                if(in_array($ca['type'],['resolve','close'],true)||!$engine->available($ca,$cs,$ct))continue;
                [$cs]=$engine->perform($ct,$cs,$ca['id'],['message'=>'Message de recette.']);
                if($cs['pending']){[$cs]=$engine->perform($ct,$cs,'__reply',[]);}
            }
            [$cs]=$engine->perform($ct,$cs,'resolve',array_fill_keys(['cause','solution','tests','result','message'],'Compte rendu de recette.'));
            [$cs]=$engine->perform($ct,$cs,'__validate_requester',[]);
            if($cs['status']==='resolved'){[$cs]=$engine->perform($ct,$cs,'close',[]);}
        }
        check(Pedagogy::finished($closedScenario,[$ct['id']=>$cs]),$scenarioName.' completes including the refusal branch');
    }
}
$s=$all['SPOPI-transmission-v4.json'];$t=$s['tickets'][0];$current=11;$trackingDisabled=false;
$wpdb=new FakeTicketDb();$wpdb->attempt=array_merge($attempt,['snapshot'=>json_encode($s),'revision'=>1,'status'=>'active']);
$state=ScenarioAttempt::initial($t);$wpdb->states=[['ticket_key'=>$t['id'],'state'=>json_encode($state)]];
$snapshot=$wpdb->attempt['snapshot'];
TicketDialogue::action(1,$t['id'],1,['action_id'=>'take']);
$before=$wpdb->states;
rejects(fn()=>TicketDialogue::action(1,$t['id'],2,['action_id'=>'transmit','message'=>'']),'An exchange requires student writing');
check($wpdb->states===$before,'Empty writing preserves saved state');
TicketDialogue::action(1,$t['id'],2,['action_id'=>'transmit','message'=>'Export en erreur 503 pour quatre personnes ; extraction disponible jusqu’à demain midi. Je conserve le suivi.']);
rejects(fn()=>(new AttemptRepository())->mutate(1,$t['id'],3,'qualify',['assignee'=>'Vous']),'Manual assignment cannot overwrite an outstanding specialist transmission');
rejects(fn()=>(new AttemptRepository())->mutate(1,$t['id'],3,'qualify',['assignee'=>'Other team']),'New training rejects invented manual assignees');
rejects(fn()=>TicketDialogue::action(1,$t['id'],2,['action_id'=>'__reply']),'Stale revision rejected');
TicketDialogue::action(1,$t['id'],3,['action_id'=>'__reply']);
$after=json_decode($wpdb->states[0]['state'],true);
check($after['status']==='diagnosing'&&$after['fields']['assignee']==='Vous','Reply resumes and restores the follow-up owner');
check($snapshot===$wpdb->attempt['snapshot'],'Stored snapshot remains unchanged');
$view=StudentView::build($wpdb->attempt,[$t['id']=>$after],false);
check($view['tickets'][0]['dialogue_mode']==='scripted'&&!isset($view['tickets'][0]['ai_recipients']),'UI exposes scripted actions instead of AI chat');
check(!str_contains(json_encode($view),'reference_facts')&&!str_contains(json_encode($view),'expected_solution'),'Private facts and corrections stay private');
$before=$wpdb->states;
rejects(fn()=>TicketDialogue::send(1,$t['id'],4,'requester','Bonjour'),'Stale free-chat endpoint is disabled');
check($wpdb->states===$before&&OpenAI::$calls===0,'Disabled chat records nothing and spends no quota');
$current=12;rejects(fn()=>TicketDialogue::action(1,$t['id'],4,['action_id'=>'communicate','message'=>'Bonjour']),'Another student cannot act');$current=11;
$r=$all['SPOPI-s07-cloture-v4.json'];$rt=$r['tickets'][0];$rs=ScenarioAttempt::initial($rt);
[$rs]=$engine->perform($rt,$rs,'take',[]);[$rs]=$engine->perform($rt,$rs,'verify',[]);
$report=array_fill_keys(['cause','solution','tests','result','message'],'aa');
[$rs]=$engine->perform($rt,$rs,'resolve',$report);
rejects(fn()=>$engine->perform($rt,$rs,'close',[]),'No closure before requester validation');
[$rs]=$engine->perform($rt,$rs,'__validate_requester',[]);check($rs['status']==='reopened','Scripted refusal reopens the ticket');
[$rs]=$engine->perform($rt,$rs,'verify_again',[]);[$rs]=$engine->perform($rt,$rs,'resolve',$report);
[$rs]=$engine->perform($rt,$rs,'__validate_requester',[]);[$rs]=$engine->perform($rt,$rs,'close',[]);
$rs['evidence']=array_fill_keys($rt['trace_required'],'aa');
check(Pedagogy::finished($r,[$rt['id']=>$rs]),'Structural completion is separate from writing quality');
$context=AttemptCorrection::context(['snapshot'=>json_encode($r)],[$rt['id']=>$rs],[]);
check(count(array_filter($context['criteres'],fn($c)=>str_starts_with($c['id'],'writing_')))===3,'Every scenario evaluates language, clarity and audience');
$answer=['criteria'=>array_map(fn($c)=>['id'=>$c['id'],'status'=>'non_demontre','evidence'=>'aa','explanation'=>'Le texte ne permet pas de comprendre le travail.','improvement'=>'Décrire les faits, tests et résultats avec des phrases précises.'],$context['criteres'])];
$options['ouinpo_ai_enabled']=1;OpenAI::$answer=json_encode($answer);
check(count(AttemptCorrection::generate($context))===count($context['criteres']),'AI evaluates the submitted writing using the full rubric');
check(OpenAI::$calls===1,'Provider is called only for assessment');
rejects(fn()=>TicketAi::request('dialogue','',[]),'Provider bridge rejects role-play');
$invented=$answer;$invented['criteria'][0]['evidence']='INVENTED';rejects(fn()=>AttemptCorrection::validate($invented,$context),'Invented evidence rejected');
$empty=$answer;array_pop($empty['criteria']);rejects(fn()=>AttemptCorrection::validate($empty,$context),'Missing writing criterion rejected');
$praise=$answer;$praise['criteria'][0]['status']='satisfaisant';rejects(fn()=>AttemptCorrection::validate($praise,$context),'aa cannot substantiate satisfaction');
$events=[['id'=>1,'ticket_key'=>$rt['id'],'event_type'=>'user_reply','created_at'=>'2026-09-29 10:00:00','payload'=>['text'=>'SCRIPTED_REPLY_NOT_STUDENT_WRITING']]];
$withReply=AttemptCorrection::context(['snapshot'=>json_encode($r)],[$rt['id']=>$rs],$events);
$bad=$answer;$bad['criteria'][3]['evidence']='SCRIPTED_REPLY_NOT_STUDENT_WRITING';rejects(fn()=>AttemptCorrection::validate($bad,$withReply),'Scripted character prose cannot substantiate a writing judgment');
$events[]=['id'=>2,'ticket_key'=>$rt['id'],'event_type'=>'ticket_reset','created_at'=>'2026-09-29 10:01:00','payload'=>['text'=>'Reset']];
check(!str_contains(json_encode(AttemptCorrection::context(['snapshot'=>json_encode($r)],[$rt['id']=>$rs],$events)),'SCRIPTED_REPLY_NOT_STUDENT_WRITING'),'Reset excludes previous attempt messages from correction');
$legacy=$all['SPOPI-s07-cloture-v4.json'];unset($legacy['tickets'][0]['requester_validation']['replies']);
rejects(fn()=>$engine->perform($legacy['tickets'][0],array_merge($rs,['status'=>'resolved','requester_validation'=>[]]),'__validate_requester',[]),'Missing legacy script never fabricates confirmation');
echo "Total: $checks checks passed, including scripted curriculum and writing assessment.\n";
}
