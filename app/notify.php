<?php
/* Notifications internes, communes à tous les modules (table notifications, migration 008).
   Les destinataires sont toujours choisis par permission (users_with) ou par lien direct avec l'élément (auteur, affecté, demandeur). */

/** Catégories affichées (filtre de la page Notifications) : routes de destination qui en font partie. */
const NOTIF_CATEGORIES=[
  'production'=>['Production',['production','productions','production_new','operator']],
  'stock'=>['Stock',['stock','stock_request','stock_requests','stock_exit','stock_exits','material','materials','inventory','inventories','stock_adjustments','stock_receipt','stock_receipts']],
  'caisse'=>['Caisse et finance',['cash_exit','cash_voucher','cash_vouchers','register','cash','refund','refunds','fin_agent','finance','transactions','dues','receipt','invoice']],
  'commercial'=>['Demandes et devis',['request','requests','my_sales','quote','quotes','customer','customers']],
  'accueil'=>['Accueil et livraisons',['reception','ticket','deliveries','delivery','delivery_note','delivery_notes']],
  'rh'=>['Ressources humaines',['leaves','att_corrections','hr_sheets','employee','employees','attendance','hr']],
  'machines'=>['Machines',['machine','machines']],
  'admin'=>['Administration',['user','users','roles','settings','sessions','devices']],
];

function has_notifications(): bool { static $h=null; if($h===null){ try{ q('SELECT 1 FROM notifications LIMIT 0'); $h=true; } catch(PDOException){ $h=false; } } return $h; }

/** Préfixe des notifications prioritaires (la priorité est portée par le message : pas de colonne supplémentaire). */
const NOTIF_URGENT='Urgent · ';
/** Fenêtre anti-doublon : même message et même lien que la dernière notification non lue du destinataire (double clic, renvoi du formulaire). */
const NOTIF_DEDUP_MINUTES=10;

/** Notification interne à une liste d'utilisateurs (sans doublon, jamais à soi-même, uniquement des comptes ERP actifs existants).
    Sans table (base non migrée) : rien. Retourne le nombre de notifications créées. */
function notify(array $users,string $msg,?string $link=null,bool $urgent=false): int {
  global $db;
  if(!has_notifications()) return 0;
  $ids=array_values(array_filter(array_unique(array_map('intval',$users)),fn($u)=>$u>0 && $u!==uid()));
  if(!$ids) return 0;
  $link=$link!==null&&preg_match('/^[a-z_]+(&[^\s"\'<>]*)?$/u',$link)?mb_substr($link,0,120):null;   // une route interne seulement
  $msg=mb_substr(($urgent?NOTIF_URGENT:'').$msg,0,255); $made=0; $dup=0;
  try {
    $active=q('SELECT id FROM users WHERE active=1 AND id IN('.implode(',',array_fill(0,count($ids),'?')).')',$ids)->fetchAll(PDO::FETCH_COLUMN);
    foreach($active as $u){
      /* Doublon = identique à la DERNIÈRE notification du destinataire (encore non lue, récente) : un aller-retour réel
         (réaffectation A → B → A → B) n'est jamais masqué, puisqu'une autre notification s'est intercalée. */
      $prev=q('SELECT message,link,read_at FROM notifications WHERE user_id=? AND created_at>=NOW()-INTERVAL '.NOTIF_DEDUP_MINUTES.' MINUTE ORDER BY id DESC LIMIT 1',[(int)$u])->fetch();
      if($prev && $prev['read_at']===null && $prev['message']===$msg && $prev['link']===$link){ $dup++; continue; }
      q('INSERT INTO notifications(user_id,message,link) VALUES(?,?,?)',[(int)$u,$msg,$link]); $made++;
    }
    /* Diagnostic sans donnée personnelle : seulement la destination, les compteurs et l'auteur (identifiant). */
    if(!$made) error_log(sprintf('notify: aucune notification créée (lien=%s, destinataires=%d, actifs=%d, doublons=%d, auteur=#%d)',$link??'-',count($ids),count($active),$dup,uid()));
  } catch(PDOException $e){
    /* Dans une transaction : l'appelant annule tout (rollback), l'action et ses notifications restent indissociables. Après validation :
       l'action est enregistrée, l'échec de la notification ne doit pas la faire passer pour un échec (ni provoquer une double saisie). */
    error_log(sprintf('notify: échec d’insertion (lien=%s, destinataires=%d, auteur=#%d) : %s',$link??'-',count($ids),uid(),$e->getMessage()));
    if($db->inTransaction()) throw $e;
  }
  return $made;
}
function notif_is_urgent(string $msg): bool { return str_starts_with($msg,NOTIF_URGENT); }
function notif_text(string $msg): string { return notif_is_urgent($msg)?substr($msg,strlen(NOTIF_URGENT)):$msg; }

/** Responsables d'un département (service) : comptes actifs rattachés au département (users.department_id) qui peuvent affecter les demandes
    dans l'agence. Aucun responsable désigné : liste vide (l'appelant se rabat sur les responsables de l'agence). */
function notify_dept(int $dep,int $agency): array {
  if(!$dep) return [];
  $ids=array_values(array_unique([...notify_perm('requests.assign',$agency),...notify_perm('dept.supervise',$agency)])); if(!$ids) return [];
  return array_map('intval',q('SELECT id FROM users WHERE active=1 AND department_id=? AND id IN('.implode(',',array_fill(0,count($ids),'?')).')',[$dep,...$ids])->fetchAll(PDO::FETCH_COLUMN));
}
/** Destinataires par permission dans une agence (0 = toutes) : identifiants seulement. */
function notify_perm(string $perm,int $agency=0): array { return array_keys(users_with($perm,$agency?:null)); }

function unread_notifications(): int { return has_notifications()&&uid()?(int)q('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL',[uid()])->fetchColumn():0; }

/** Catégorie d'une notification d'après sa route de destination. */
function notif_category(?string $link): string {
  $route=$link!==null&&$link!==''?strtok($link,'&'):'';
  foreach(NOTIF_CATEGORIES as $k=>[,$routes]) if(in_array($route,$routes,true)) return $k;
  return 'autre';
}
