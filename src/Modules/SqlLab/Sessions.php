<?php
namespace Ouinpo\Suite\Modules\SqlLab;
use WP_Error;
defined('ABSPATH') || exit;

final class Sessions
{
    public static function settings(array $row): array { return json_decode($row['settings']??'{}',true)?:[]; }
    public static function copies(int $id): int { global $wpdb;return (int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.Lab::table()." WHERE kind='work' AND parent=%d",$id)); }
    public static function dependentCopies(int $base): int {
        global $wpdb;$table=Lab::table();$sources=[];$total=0;
        foreach($wpdb->get_results("SELECT id,settings FROM $table WHERE kind='space'",ARRAY_A)?:[] as $session)$sources[(int)$session['id']]=(int)(self::settings($session)['source']['id']??0);
        foreach($wpdb->get_results("SELECT parent,settings FROM $table WHERE kind='work'",ARRAY_A)?:[] as $work){
            $origin=(int)(self::settings($work)['origin']['source_id']??0);
            if($origin===$base||($sources[(int)$work['parent']]??0)===$base)$total++;
        }
        return $total;
    }
    private static function recordOrigins(array $session): bool {
        global $wpdb;$origin=['session'=>(int)$session['id'],'session_rev'=>(int)$session['rev'],'source_id'=>(int)(self::settings($session)['source']['id']??0)];
        foreach($wpdb->get_results($wpdb->prepare('SELECT id,settings FROM '.Lab::table()." WHERE kind='work' AND parent=%d",$session['id']),ARRAY_A)?:[] as $work){$settings=self::settings($work);if(!isset($settings['origin'])){$settings['origin']=$origin;if($wpdb->update(Lab::table(),['settings'=>wp_json_encode($settings)],['id'=>$work['id']])===false)return false;}}
        return true;
    }
    private static function prepare(array $p,?array $old) {
        if(!Lab::teacher())return Lab::error('Accès enseignant requis',403);
        $title=trim(sanitize_text_field($p['title']??($old['title']??(!isset($p['source'])?'Séance SQL':''))));
        if($title==='')return Lab::error('Le nom de la séance est obligatoire.');
        $settings=$old?self::settings($old):[];
        if(array_key_exists('targets',$p)||array_key_exists('members',$p)||!$old){$members=Audience::resolve($p);if(is_wp_error($members))return $members;$settings['targets']=$p['targets']??['students'=>$members];}
        else $members=array_map('intval',json_decode($old['members'],true)?:[]);
        $source=$p['source']??null;
        if($source!==null){
            if(!is_array($source))return Lab::error('Base initiale invalide.');
            $kind=$source['kind']??'';
            if(!in_array($kind,['keep','work','file','current','empty'],true))return Lab::error('Choisissez la base initiale.');
            if($kind==='keep'){
                if(!$old)return Lab::error('Choisissez une base initiale pour la nouvelle séance.');
                $payload=$old['payload'];
            }elseif($kind==='work'){
                $base=Lab::row(absint($source['id']??0));
                if(!$base||$base['kind']!=='work'||(int)$base['owner']!==get_current_user_id())return Lab::error('Choisissez une de vos bases personnelles enregistrées.',403);
                if(isset($source['rev'])&&(int)$source['rev']!==(int)$base['rev'])return Lab::error('La base initiale a changé. Sélectionnez-la à nouveau avant d’enregistrer.',409);
                $payload=$base['payload'];$settings['source']=['kind'=>'work','id'=>(int)$base['id'],'label'=>$base['title'],'rev'=>(int)$base['rev']];
            }else{
                $payload=Lab::payload($p['payload']??null);if($payload===false)return Lab::error('Base initiale invalide : fichier SQLite de 2 Mio maximum, script de 100 Ko maximum.');
                $label=$kind==='empty'?'Base vide':wp_html_excerpt(sanitize_text_field($source['label']??($kind==='file'?'Fichier SQLite':'Base ouverte')),100,'');
                $settings['source']=['kind'=>$kind,'label'=>$label];
                if($kind==='current'&&!empty($source['id'])){
                    $base=Lab::row(absint($source['id']));
                    if($base&&$base['kind']==='work'&&(int)$base['owner']===get_current_user_id())$settings['source']['id']=(int)$base['id'];
                }
            }
        }elseif(isset($p['payload'])){
            // Compatibility with the initial SQL Lab API.
            $payload=Lab::payload($p['payload']);if($payload===false)return Lab::error('Base SQLite invalide.');
            $settings['source']=['kind'=>'legacy','label'=>'Base initiale enregistrée'];
        }elseif($old){$payload=$old['payload'];}
        else return Lab::error('Attachez une base initiale ou choisissez Base vide.');
        $validated=Lab::payload(json_decode($payload,true));if($validated===false)return Lab::error('Base initiale invalide.');
        return ['title'=>wp_html_excerpt($title,100,''),'payload'=>$validated,'members'=>wp_json_encode(array_values(array_unique($members))),'settings'=>wp_json_encode($settings)];
    }
    public static function create(array $p) {
        global $wpdb;$data=self::prepare($p,null);if(is_wp_error($data))return $data;
        $count=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.Lab::table()." WHERE owner=%d AND kind IN ('work','space')",get_current_user_id()));
        if($count>=10)return Lab::error('Quota : 10 bases ou séances par compte',429);
        $id=Lab::insert(array_merge($data,['kind'=>'space']));
        return $id?['id'=>$id,'rev'=>1,'recipients'=>count(json_decode($data['members'],true))]:Lab::error('Création impossible',500);
    }
    public static function update(array $old,array $p) {
        global $wpdb;if(!Lab::teacher())return Lab::error('Accès enseignant requis',403);
        if((int)($p['rev']??0)!==(int)$old['rev'])return Lab::error('La séance a été modifiée dans une autre page. Rechargez sa fiche avant de réessayer.',409);
        $data=self::prepare($p,$old);if(is_wp_error($data))return $data;
        if(!self::recordOrigins($old))return Lab::error('Impossible de conserver les liens avec les travaux existants.',500);
        if(!Lab::insert(['owner'=>$old['owner'],'kind'=>'version','parent'=>$old['id'],'title'=>$old['title'],'rev'=>$old['rev'],'payload'=>$old['payload'],'members'=>$old['members'],'settings'=>$old['settings']??null]))return Lab::error('Historique impossible à enregistrer',500);
        $data['rev']=(int)$old['rev']+1;$data['updated']=current_time('mysql',true);
        if($wpdb->update(Lab::table(),$data,['id'=>$old['id']])===false)return Lab::error('Modification impossible',500);
        $versions=$wpdb->get_col($wpdb->prepare('SELECT id FROM '.Lab::table()." WHERE parent=%d AND kind='version' ORDER BY id DESC LIMIT 100 OFFSET 20",$old['id']));foreach($versions as $v)$wpdb->delete(Lab::table(),['id'=>$v]);
        return ['id'=>(int)$old['id'],'rev'=>$data['rev'],'recipients'=>count(json_decode($data['members'],true)),'copies_preserved'=>self::copies((int)$old['id'])];
    }
    public static function delete(array $row,array $p) {
        global $wpdb;if(!Lab::teacher())return Lab::error('Accès enseignant requis',403);
        if(isset($p['rev'])&&(int)$p['rev']!==(int)$row['rev'])return Lab::error('La séance a changé. Actualisez la liste avant de supprimer.',409);
        $count=self::copies((int)$row['id']);
        if($count)return Lab::error('Suppression interdite : '.$count.' travail(aux) individuel(s) lié(s). Supprimez d’abord les travaux souhaités dans la gestion des travaux.',409);
        if($wpdb->query($wpdb->prepare('DELETE FROM '.Lab::table()." WHERE id=%d OR (parent=%d AND kind='version')",$row['id'],$row['id']))===false)return Lab::error('Suppression impossible',500);return ['deleted'=>true];
    }
}
