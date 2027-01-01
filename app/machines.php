<?php
/* Machines et équipements (migration 011) : parc, disponibilité, maintenances, pannes, compteurs, affectation aux étapes de production. */
const MACHINE_STATUSES=['Disponible','En service','En maintenance','En panne','Hors service'];
const MACHINE_USABLE=['Disponible','En service'];                     // seules ces machines s'affectent sans dérogation
const MEVENT_KINDS=['preventive'=>'Maintenance préventive','corrective'=>'Maintenance corrective','panne'=>'Panne','compteur'=>'Relevé de compteur',
  'etat'=>'Changement d’état','modification'=>'Modification','derogation'=>'Affectation dérogatoire'];

function has_machines(): bool { static $h=null; if($h===null){ try{ q('SELECT 1 FROM machines LIMIT 0'); $h=true; } catch(PDOException){ $h=false; } } return $h; }
function machine_categories(): array { return array_values(array_unique(array_filter(array_map('trim',explode(',',setting('machines.categories','Autre')))))); }
function machine_usable(array $m): bool { return (int)$m['active']===1 && in_array($m['status'],MACHINE_USABLE,true); }
function machine_event(int $mid,string $kind,string $desc,array $x=[]): int {
  q('INSERT INTO machine_events(machine_id,kind,number,description,cost,counter_value,provider,status,production_id,user_id) VALUES(?,?,?,?,?,?,?,?,?,?)',
    [$mid,$kind,$x['number']??null,mb_substr($desc,0,1000),(int)($x['cost']??0),$x['counter']??null,$x['provider']??null,$x['status']??'Clôturée',$x['production_id']??null,uid()]);
  return (int)$GLOBALS['db']->lastInsertId();
}
/** Machines affectables à un bon (même agence, actives), avec leur disponibilité. */
function machines_for(int $agency): array { return has_machines()?q('SELECT id,code,name,status,active FROM machines WHERE agency_id=? AND active=1 ORDER BY name',[$agency])->fetchAll(PDO::FETCH_UNIQUE):[]; }
/** Indicateurs du parc (tableaux de bord). */
function machine_kpis(?int $agency=null): array {
  if(!has_machines()) return [];
  $w=$agency?' AND agency_id=?':''; $p=$agency?[$agency]:[];
  $by=q("SELECT status,COUNT(*) FROM machines WHERE active=1$w GROUP BY status",$p)->fetchAll(PDO::FETCH_KEY_PAIR);
  return ['total'=>array_sum($by),'by'=>$by,'down'=>(int)($by['En panne']??0),'maint'=>(int)($by['En maintenance']??0),
    'due'=>(int)q("SELECT COUNT(*) FROM machines WHERE active=1 AND status<>'Hors service' AND next_maintenance IS NOT NULL AND next_maintenance<=DATE_ADD(CURDATE(),INTERVAL 7 DAY)$w",$p)->fetchColumn()];
}
