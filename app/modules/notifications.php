<?php
/* Notifications (tout utilisateur connecté, indépendant des modules) : liste paginée, filtres Toutes / Non lues et par catégorie,
   « Tout marquer comme lu ». Les notifications affichées sont marquées lues à la consultation. */
$me=uid();
/* Cloche (actualisation automatique, sans rechargement) : compteur et 8 plus récentes de l'utilisateur connecté uniquement. Aucune donnée
   d'un autre compte : toutes les requêtes sont filtrées sur user_id. Le contrôle d'accès des pages ciblées reste celui de chaque module. */
if($r==='notif_feed'){
  header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
  if(!has_notifications()) exit(json_encode(['unread'=>0,'items'=>[],'off'=>true]));
  $today=(string)q('SELECT CURDATE()')->fetchColumn(); $labels=array_map(fn($c)=>$c[0],NOTIF_CATEGORIES)+['autre'=>'Général'];
  $items=array_map(fn($x)=>['id'=>(int)$x['id'],'text'=>notif_text($x['message']),'urgent'=>notif_is_urgent($x['message']),'module'=>$labels[notif_category($x['link'])],
    'time'=>substr($x['created_at'],0,10)===$today?'Aujourd’hui '.substr($x['created_at'],11,5):date('d/m/Y H:i',strtotime($x['created_at'])),'at'=>$x['created_at'],
    'new'=>$x['read_at']===null,'href'=>'?r=notif_open&id='.(int)$x['id']],
    q('SELECT id,message,link,read_at,created_at FROM notifications WHERE user_id=? ORDER BY created_at DESC,id DESC LIMIT 8',[$me])->fetchAll());
  exit(json_encode(['unread'=>unread_notifications(),'items'=>$items],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP));
}
if(!has_notifications()){ if($r==='notif_open') go('notifications'); view('notifications',['rows'=>[],'total'=>0,'unread'=>0,'page'=>1,'pages'=>1,'cats'=>[],'off'=>true]); return; }
/* Ouvrir une notification : marquée lue puis redirection vers sa destination (route interne vérifiée) ; celle d'un autre compte : ignorée. */
if($r==='notif_open'){
  $n=q('SELECT id,link FROM notifications WHERE id=? AND user_id=?',[(int)get('id'),$me])->fetch();
  if(!$n) go('notifications');
  q('UPDATE notifications SET read_at=NOW() WHERE id=? AND user_id=? AND read_at IS NULL',[$n['id'],$me]);
  go($n['link']!==null&&preg_match('/^[a-z_]+(&[^\s"\'<>]*)?$/u',$n['link'])?$n['link']:'notifications');
}
if($_SERVER['REQUEST_METHOD']==='POST'){
  $ajax=post('ajax')==='1';
  if(post('action')==='read_all'){ $n=q('UPDATE notifications SET read_at=NOW() WHERE user_id=? AND read_at IS NULL',[$me])->rowCount(); $msg=$n?"$n notification(s) marquée(s) comme lue(s).":'Aucune notification non lue.'; }
  elseif(post('action')==='read'){ $n=q('UPDATE notifications SET read_at=NOW() WHERE id=? AND user_id=? AND read_at IS NULL',[(int)post('id'),$me])->rowCount(); $msg=$n?'Notification marquée comme lue.':'Notification déjà lue.'; }
  else $msg='';
  if($ajax){ header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); exit(json_encode(['ok'=>true,'unread'=>unread_notifications()])); }
  if($msg) flash($msg); go('notifications');
}
$w='user_id=?'; $p=[$me];
if(get('show')==='unread') $w.=' AND read_at IS NULL';
$cat=get('cat');
if(isset(NOTIF_CATEGORIES[$cat])){ $routes=NOTIF_CATEGORIES[$cat][1]; $w.=" AND SUBSTRING_INDEX(link,'&',1) IN(".qmarks($routes).')'; array_push($p,...$routes); }
elseif($cat==='autre'){ $all=array_merge(...array_map(fn($c)=>$c[1],array_values(NOTIF_CATEGORIES))); $w.=" AND (link IS NULL OR link='' OR SUBSTRING_INDEX(link,'&',1) NOT IN(".qmarks($all).'))'; array_push($p,...$all); }
else $cat='';
$total=(int)q("SELECT COUNT(*) FROM notifications WHERE $w",$p)->fetchColumn(); $per=30; $pages=max(1,(int)ceil($total/$per)); $page=max(1,min((int)get('page'),$pages));
/* Non lues : l'affichage les marque lues, donc toujours la 1re page de ce qui reste (un OFFSET sauterait des non lues). */
if(get('show')==='unread'){ $page=1; $pages=1; }
$rows=q("SELECT * FROM notifications WHERE $w ORDER BY created_at DESC,id DESC LIMIT $per OFFSET ".(($page-1)*$per),$p)->fetchAll();
/* Catégories présentes pour cet utilisateur (filtres proposés seulement s'ils ont un contenu) */
$cats=[]; foreach(q("SELECT SUBSTRING_INDEX(COALESCE(link,''),'&',1) r,COUNT(*) n,SUM(read_at IS NULL) u FROM notifications WHERE user_id=? GROUP BY r",[$me]) as $x){ $k=notif_category($x['r']); $cats[$k]['n']=($cats[$k]['n']??0)+(int)$x['n']; $cats[$k]['u']=($cats[$k]['u']??0)+(int)$x['u']; }
$unread=array_sum(array_column($cats,'u'));
/* Affichées = lues (comportement historique) ; elles restent signalées « Nouveau » sur cet affichage. */
$ids=array_map(fn($x)=>(int)$x['id'],array_filter($rows,fn($x)=>$x['read_at']===null));
if($ids) q('UPDATE notifications SET read_at=NOW() WHERE user_id=? AND id IN('.implode(',',$ids).')',[$me]);
view('notifications',['rows'=>$rows,'total'=>$total,'unread'=>$unread,'page'=>$page,'pages'=>$pages,'cats'=>$cats,'cat'=>$cat,'off'=>false,'today'=>(string)q('SELECT CURDATE()')->fetchColumn()]);
