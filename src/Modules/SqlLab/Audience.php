<?php
namespace Ouinpo\Suite\Modules\SqlLab;

use Ouinpo\Suite\Core\Capabilities;
use Ouinpo\Suite\Core\StudentName;
use Ouinpo\Suite\Core\ClassSubgroups;
use Ouinpo\Suite\Core\Privacy\LearningAudiencePolicy;
use WP_Error;

defined('ABSPATH') || exit;

/** Uses the same rosters and profile classes as Devoirs et rendus, without
 * requiring the Submissions module or granting its management capabilities. */
final class Audience
{
    public static function catalog(): array
    {
        global $wpdb;
        $groupsTable = $wpdb->prefix . 'ouin_exo_groups';
        $membersTable = $wpdb->prefix . 'ouin_exo_group_members';
        $groups = []; $roster = [];
        $exists = static fn($table) => $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
        if ($exists($groupsTable) && $exists($membersTable)) {
            $status = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$groupsTable} LIKE %s", 'status'));
            $where = $status ? " WHERE COALESCE(status,'active') <> 'archived'" : '';
            $groups = $wpdb->get_results("SELECT id,label FROM {$groupsTable}{$where} ORDER BY label,id", ARRAY_A) ?: [];
            $rows = $wpdb->get_results("SELECT group_id,user_id FROM {$membersTable} WHERE role='student'", ARRAY_A) ?: [];
            foreach ($rows as $row) $roster[(int)$row['group_id']][] = (int)$row['user_id'];
        }
        // Taxonomy may be unregistered when Submissions is disabled; its stored
        // profile classes remain usable without loading that module.
        $classes = $wpdb->get_results($wpdb->prepare(
            "SELECT t.term_id AS id,t.name AS label FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id=t.term_id WHERE tt.taxonomy=%s ORDER BY t.name,t.term_id",
            'ouinpo_classe'
        ), ARRAY_A) ?: [];
        $students = []; $classMembers = [];
        foreach (StudentName::getUsers() as $user) {
            $id = (int)$user->ID;
            if (!user_can($user, 'read') || !user_can($user, Capabilities::SQL_LAB_USE)
                || user_can($user, Capabilities::SQL_LAB_TEACH) || user_can($user, 'manage_options')
                || !LearningAudiencePolicy::isClassStudent($id)) continue;
            $students[] = ['id'=>$id, 'label'=>StudentName::format($user).' ('.$user->user_login.')'];
            foreach ((array)get_user_meta($id, 'ouinpo_user_classes', true) as $class) $classMembers[(int)$class][] = $id;
        }
        $eligible = array_column($students, 'id');
        $decorate = static function($row, $map) use ($eligible) {
            $id = (int)$row['id'];
            return ['id'=>$id, 'label'=>$row['label'], 'students'=>array_values(array_unique(array_intersect($map[$id]??[], $eligible)))];
        };
        $groupCatalog=[];
        foreach($groups as $group){
            $parent=$decorate($group,$roster); $groupCatalog[]=$parent;
            foreach(ClassSubgroups::all((int)$group['id']) as $key=>$subgroup){
                if(!is_array($subgroup)||!is_array($subgroup['members']??null))continue;
                $groupCatalog[]=['id'=>'subgroup:'.$group['id'].':'.$key,
                    'label'=>$group['label'].' — '.($subgroup['label']??$key),
                    // Parent class membership remains authoritative, even for stale groups.
                    'students'=>array_values(array_unique(array_intersect($parent['students'],array_map('intval',$subgroup['members']))))];
            }
        }
        return ['groups'=>$groupCatalog,
            'classes'=>array_map(static fn($c)=>$decorate($c,$classMembers),$classes), 'students'=>$students];
    }

    private static function ids($value)
    {
        if (!is_array($value) || count($value)>200) return Lab::error('Sélection de destinataires invalide.');
        $out=[];
        foreach ($value as $id) {
            if ((!is_int($id)&&!is_string($id)) || !preg_match('/^[1-9][0-9]*$/D',(string)$id) || (float)$id>PHP_INT_MAX) return Lab::error('Identifiant de destinataire invalide.');
            $out[]=(int)$id;
        }
        return array_values(array_unique($out));
    }

    public static function resolve(array $input)
    {
        $catalog=self::catalog(); $members=[];
        if (array_key_exists('targets',$input)) {
            $targets=$input['targets'];
            if (!is_array($targets) || array_diff(array_keys($targets),['groups','classes','students'])) return Lab::error('Sélection de destinataires invalide.');
            foreach (['groups','classes','students'] as $type) {
                $raw=$targets[$type]??[];
                if($type==='groups'){
                    if(!is_array($raw)||count($raw)>200)return Lab::error('Sélection de groupes invalide.');
                    $ids=[];
                    foreach($raw as $value){
                        if(!is_int($value)&&!is_string($value))return Lab::error('Identifiant de groupe invalide.');
                        // Exact catalog lookup below validates composite subgroup identifiers.
                        $ids[]=$value;
                    }
                    $ids=array_values(array_unique($ids));
                }else{$ids=self::ids($raw);if($ids instanceof WP_Error)return $ids;}
                $known=array_column($catalog[$type],null,'id');
                foreach($ids as $id){
                    if(!isset($known[$id]))return Lab::error('Un destinataire sélectionné n’est plus disponible. Actualisez la liste.');
                    $members=array_merge($members,$type==='students'?[$id]:$known[$id]['students']);
                }
            }
        } else {
            // Compatibility for clients of 0.7.18 and earlier. Existing sessions
            // retain their saved recipient IDs without a data migration.
            $raw=$input['members']??[];
            if(is_string($raw))$raw=trim($raw)===''?[]:array_map('trim',explode(',',$raw));
            $ids=self::ids($raw);if($ids instanceof WP_Error)return $ids;
            $known=array_column($catalog['students'],'id');
            foreach($ids as $id)if(!in_array($id,$known,true))return Lab::error('Élève destinataire indisponible ou non autorisé à utiliser SQL Lab.');
            $members=$ids;
        }
        $members=array_values(array_unique($members));
        if(!$members)return Lab::error('Sélectionnez au moins un groupe, une classe ou un élève autorisé.');
        if(count($members)>200)return Lab::error('200 destinataires maximum.');
        return $members;
    }
}
