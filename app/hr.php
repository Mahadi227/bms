<?php
/* Moteur RH et BMS Smart Attendance (023).
   - Les pointages bruts (att_punches) ne sont jamais modifiés : une correction validée ajoute un pointage ou en neutralise un, à part.
   - Aucune donnée biométrique : seul le numéro d'enrôlement relie un pointage à un employé.
   - Les journées (retard, absence, heures sup, anomalies) sont recalculées à la demande ; seules les feuilles mensuelles validées sont figées. */
const EMP_STATUSES=['Actif','Suspendu','Sorti'];
const CONTRACT_TYPES=['CDI','CDD','Stage','Apprentissage','Prestataire','Journalier'];
const LEAVE_TYPES=['Congé annuel','Maladie','Maternité','Permission','Absence justifiée','Mission','Autre'];
const HR_DOC_KINDS=['contrat'=>'Contrat','identite'=>'Pièce d’identité','diplome'=>'Diplôme','certificat'=>'Certificat médical','justificatif'=>'Justificatif','autre'=>'Autre'];
const PUNCH_KINDS=['entree'=>'Entrée','sortie'=>'Sortie','pause'=>'Début de pause','reprise'=>'Fin de pause','auto'=>'—'];
const HR_SECTIONS=['mensuel'=>'Synthèse mensuelle par employé','departements'=>'Rapport par département','retards'=>'Retards','absences'=>'Absences','heures_sup'=>'Heures supplémentaires','effectifs'=>'Effectifs'];

function has_hr(): bool { return has_col('employees','id'); }
function hr_holidays(): array { return array_values(array_filter(array_map('trim',explode(',',setting('hr.holidays',''))),fn($d)=>(bool)preg_match('/^\d{4}-\d{2}-\d{2}$/',$d))); }
function hr_retention(): int { return setting_int('hr.retention_months',24,6,120); }
function hr_overtime_min(): int { return setting_int('hr.overtime_min',30,0,240); }
function hr_minutes(int $m): string { return $m?sprintf('%d h %02d',intdiv($m,60),$m%60):'—'; }

/** Employé visible (périmètre agence), avec personne, département, horaire, compte. */
function hr_employee(int $id): ?array {
  [$w,$p]=in_scope('e.agency_id');
  return q("SELECT e.*,pe.full_name name,pe.email,d.name dept,a.name agency,s.name shift,u.email login,(SELECT normalized FROM person_phones ph WHERE ph.person_id=e.person_id AND ph.is_primary=1) phone
    FROM employees e JOIN persons pe ON pe.id=e.person_id JOIN agencies a ON a.id=e.agency_id LEFT JOIN departments d ON d.id=e.department_id
    LEFT JOIN hr_shifts s ON s.id=e.shift_id LEFT JOIN users u ON u.id=e.user_id WHERE e.id=?$w",[$id,...$p])->fetch() ?: null;
}
/** Employés du périmètre (filtres : département, statut, recherche, actifs seulement). */
function hr_employees(array $f=[]): array {
  [$w,$p]=in_scope('e.agency_id');
  if(!empty($f['dept'])){ $w.=' AND e.department_id=?'; $p[]=(int)$f['dept']; }
  if(!empty($f['agency'])){ $w.=' AND e.agency_id=?'; $p[]=(int)$f['agency']; }
  if(!empty($f['status'])){ $w.=' AND e.status=?'; $p[]=$f['status']; }
  if(!empty($f['active'])) $w.=" AND e.status<>'Sorti'";
  if(!empty($f['ids'])){ $w.=' AND e.id IN('.qmarks($f['ids']).')'; array_push($p,...$f['ids']); }
  if(($s=trim((string)($f['q']??'')))!==''){ $l='%'.addcslashes($s,'%_').'%'; $w.=' AND (pe.full_name LIKE ? OR e.number LIKE ? OR e.job_title LIKE ? OR e.enroll_no=?)'; array_push($p,$l,$l,$l,$s); }
  return q("SELECT e.*,pe.full_name name,d.name dept,a.name agency,s.name shift FROM employees e JOIN persons pe ON pe.id=e.person_id JOIN agencies a ON a.id=e.agency_id
    LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN hr_shifts s ON s.id=e.shift_id WHERE 1=1$w ORDER BY pe.full_name LIMIT 2000",$p)->fetchAll();
}
function hr_event(int $emp,string $kind,string $details,?string $eff=null): void {
  q('INSERT INTO hr_events(employee_id,kind,details,effective_date,user_id) VALUES(?,?,?,?,?)',[$emp,$kind,mb_substr($details,0,255),$eff,uid()]);
}
function hr_date(?string $d): ?string { return $d && preg_match('/^\d{4}-\d{2}-\d{2}$/',$d) && strtotime($d)?$d:null; }

/* ---------- Réception des pointages (terminal ou fichier) ---------- */
function att_parse_time(string $s): ?string {
  $s=trim(str_replace('T',' ',$s)); $s=preg_replace('/(Z|[+-]\d{2}:?\d{2})$/','',$s);
  foreach(['Y-m-d H:i:s','Y-m-d H:i','d/m/Y H:i:s','d/m/Y H:i','Y/m/d H:i:s','Y/m/d H:i','d-m-Y H:i:s','d-m-Y H:i'] as $f){
    $d=DateTime::createFromFormat("!$f",$s); if($d && $d->format($f)===$s) return $d->format('Y-m-d H:i:s'); }
  return null;
}
function att_kind(string $k): string {
  $k=mb_strtolower(trim($k));
  return match(true){ in_array($k,['0','in','entree','entrée','check-in','checkin','c/in','e'],true)=>'entree', in_array($k,['1','out','sortie','check-out','checkout','c/out','s'],true)=>'sortie',
    in_array($k,['2','break out','pause','break-out'],true)=>'pause', in_array($k,['3','break in','reprise','break-in'],true)=>'reprise', default=>'auto' };
}
/** Enregistre un lot de pointages [enroll, horodatage, type] ; doublons ignorés (même employé, même instant), horodatages invalides rejetés. */
function att_ingest(array $rows,string $source,?int $device,?string $file=null): array {
  global $db;
  $map=q('SELECT enroll_no,id FROM employees WHERE enroll_no IS NOT NULL')->fetchAll(PDO::FETCH_KEY_PAIR);
  $min=date('Y-m-d H:i:s',strtotime('-'.hr_retention().' months')); $max=date('Y-m-d H:i:s',time()+600);
  q('INSERT INTO att_imports(source,device_id,filename,total,user_id) VALUES(?,?,?,?,?)',[$source,$device,$file?mb_substr($file,0,160):null,count($rows),uid()?:null]); $imp=(int)$db->lastInsertId();
  $n=['inserted'=>0,'duplicates'=>0,'rejected'=>0,'unknown'=>0,'import'=>$imp];
  $ins=$db->prepare('INSERT IGNORE INTO att_punches(employee_id,enroll_no,punched_at,kind,source,device_id,import_id) VALUES(?,?,?,?,?,?,?)');
  foreach($rows as $r){
    $en=mb_substr(trim((string)($r[0]??'')),0,20); $t=att_parse_time((string)($r[1]??''));
    if($en===''||!preg_match('/^[\w.-]+$/u',$en)||!$t||$t<$min||$t>$max){ $n['rejected']++; continue; }
    $ins->execute([$map[$en]??null,$en,$t,att_kind((string)($r[2]??'')),$source,$device,$imp]);
    if($ins->rowCount()){ $n['inserted']++; if(!isset($map[$en])) $n['unknown']++; } else $n['duplicates']++;
  }
  q('UPDATE att_imports SET inserted=?,duplicates=?,rejected=? WHERE id=?',[$n['inserted'],$n['duplicates'],$n['rejected'],$imp]);
  return $n;
}
/** Lecture d'un fichier exporté par le logiciel du terminal : identifiant ; date-heure ; type (facultatif). Séparateur ; , ou tabulation, en-tête facultatif. */
function att_read_file(string $path): array {
  $raw=(string)file_get_contents($path,false,null,0,5*1024*1024); $raw=preg_replace('/^\xEF\xBB\xBF/','',$raw);
  if(!mb_check_encoding($raw,'UTF-8')) $raw=mb_convert_encoding($raw,'UTF-8','Windows-1252');
  $lines=preg_split('/\r\n|\r|\n/',trim($raw)); if(!$lines||$lines===['']) return [];
  $sep=substr_count($lines[0],';')?';':(substr_count($lines[0],"\t")?"\t":',');
  $out=[]; foreach($lines as $i=>$l){ if(trim($l)==='') continue; $c=str_getcsv($l,$sep);
    if($i===0 && !att_parse_time((string)($c[1]??''))) continue;   // en-tête
    $out[]=[$c[0]??'',$c[1]??'',$c[2]??'']; }
  return $out;
}

/* ---------- Calcul des présences ---------- */
/** Pointages retenus par employé et par jour : bruts non neutralisés + ajouts validés. [emp][Y-m-d] = liste triée de ['ts','src','id'] */
function att_punches_for(array $emp,string $from,string $to): array {
  $out=[]; if(!$emp) return $out;
  $add=function(array $r,string $src) use(&$out){ $out[(int)$r['employee_id']][substr($r['punched_at'],0,10)][]=['ts'=>strtotime($r['punched_at']),'src'=>$src,'id'=>(int)$r['id'],'kind'=>$r['kind']??'auto']; };
  foreach(q('SELECT p.id,p.employee_id,p.punched_at,p.kind,p.source FROM att_punches p WHERE p.employee_id IN('.qmarks($emp).') AND p.punched_at>=? AND p.punched_at<?+INTERVAL 1 DAY
      AND NOT EXISTS(SELECT 1 FROM att_corrections c WHERE c.punch_id=p.id AND c.action=\'annulation\' AND c.status=\'Validée\')',[...$emp,$from,$to])->fetchAll() as $r) $add($r,$r['source']);
  foreach(q("SELECT c.id,c.employee_id,c.punched_at,'auto' kind FROM att_corrections c WHERE c.action='ajout' AND c.status='Validée' AND c.employee_id IN(".qmarks($emp).') AND c.punched_at>=? AND c.punched_at<?+INTERVAL 1 DAY',[...$emp,$from,$to])->fetchAll() as $r) $add($r,'correction');
  foreach($out as &$days) foreach($days as &$l) usort($l,fn($a,$b)=>$a['ts']<=>$b['ts']); unset($days,$l);
  return $out;
}
/** Une journée : arrivée = premier pointage, départ = dernier ; temps travaillé = somme des paires (entrée → sortie), pauses entre les paires. */
function att_day(array $p,?array $shift,string $date,bool $workday,?string $leave): array {
  $d=['in'=>null,'out'=>null,'worked'=>0,'breaks'=>0,'late'=>0,'early'=>0,'overtime'=>0,'count'=>count($p),'status'=>'','anomaly'=>null,'punches'=>$p];
  $n=count($p);
  if($n){ $d['in']=date('H:i',$p[0]['ts']); if($n>1) $d['out']=date('H:i',$p[$n-1]['ts']);
    for($i=0;$i+1<$n;$i+=2) $d['worked']+=intdiv($p[$i+1]['ts']-$p[$i]['ts'],60);
    for($i=1;$i+1<$n;$i+=2) $d['breaks']+=intdiv($p[$i+1]['ts']-$p[$i]['ts'],60);
    if($n%2) $d['anomaly']=$n===1?'Sortie manquante':'Nombre de pointages impair'; }
  if($leave){ $d['status']='Congé'; if($n) $d['anomaly']='Pointage pendant un congé'; return $d; }
  if(!$workday){ $d['status']=$n?'Présent (hors horaire)':'Repos'; if($n && $shift) $d['overtime']=$d['worked']; return $d; }
  if(!$n){ $d['status']='Absent'; return $d; }
  if($shift){
    $start=strtotime("$date {$shift['start_time']}"); $end=strtotime("$date {$shift['end_time']}");
    $sched=max(0,intdiv($end-$start,60)-(int)$shift['break_minutes']);
    if($p[0]['ts']>$start+60*(int)$shift['grace_minutes']) $d['late']=intdiv($p[0]['ts']-$start,60);
    if($n>1 && $p[$n-1]['ts']<$end) $d['early']=intdiv($end-$p[$n-1]['ts'],60);
    $over=$d['worked']-$sched; if($over>=hr_overtime_min()) $d['overtime']=$over;
  }
  $d['status']=$d['late']?'Retard':'Présent';
  return $d;
}
/** Jours de la période par employé (jamais au-delà d'aujourd'hui) + totaux. */
function att_compute(array $emps,string $from,string $to): array {
  $out=[]; if(!$emps) return $out; $to=min($to,date('Y-m-d'));
  $ids=array_map(fn($e)=>(int)$e['id'],$emps);
  $shifts=q('SELECT * FROM hr_shifts')->fetchAll(PDO::FETCH_UNIQUE); $hol=array_flip(hr_holidays());
  $P=att_punches_for($ids,$from,$to);
  $leaves=[]; foreach(q("SELECT employee_id,type,start_date,end_date FROM hr_leaves WHERE status='Validée' AND employee_id IN(".qmarks($ids).') AND start_date<=? AND end_date>=?',[...$ids,$to,$from])->fetchAll() as $l) $leaves[(int)$l['employee_id']][]=$l;
  foreach($emps as $e){
    $id=(int)$e['id']; $sh=$e['shift_id']?($shifts[$e['shift_id']]??null):null; $wd=$sh?array_map('intval',explode(',',$sh['work_days'])):[];
    $t=['workdays'=>0,'present'=>0,'absent'=>0,'leave'=>0,'late_count'=>0,'late'=>0,'worked'=>0,'overtime'=>0,'anomalies'=>0]; $days=[];
    for($ts=strtotime(max($from,$e['hire_date']));$ts<=strtotime($to);$ts+=86400){
      $date=date('Y-m-d',$ts); if($e['end_date'] && $date>$e['end_date']) break;
      $lv=null; foreach($leaves[$id]??[] as $l) if($date>=$l['start_date'] && $date<=$l['end_date']){ $lv=$l['type']; break; }
      $work=$sh && in_array((int)date('N',$ts),$wd,true) && !isset($hol[$date]);
      $d=att_day($P[$id][$date]??[],$sh,$date,$work,$lv); $days[$date]=$d;
      if($work) $t['workdays']++;
      if($d['status']==='Absent') $t['absent']++; elseif($d['status']==='Congé'){ if($work) $t['leave']++; } elseif($d['count']) $t['present']++;
      if($d['late']){ $t['late_count']++; $t['late']+=$d['late']; }
      $t['worked']+=$d['worked']; $t['overtime']+=$d['overtime']; if($d['anomaly']) $t['anomalies']++;
    }
    $out[$id]=['emp'=>$e,'days'=>$days,'tot'=>$t];
  }
  return $out;
}
function att_month(string $m): array { $m=preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$m)?$m:date('Y-m'); return [$m,"$m-01",date('Y-m-t',strtotime("$m-01"))]; }
/** Nombre de jours ouvrés (selon l'horaire de l'employé) d'un intervalle, pour un congé. */
function hr_leave_days(array $e,string $from,string $to): int {
  $sh=$e['shift_id']?q('SELECT work_days FROM hr_shifts WHERE id=?',[$e['shift_id']])->fetchColumn():null; $wd=$sh?array_map('intval',explode(',',$sh)):[1,2,3,4,5]; $hol=array_flip(hr_holidays()); $n=0;
  for($ts=strtotime($from);$ts<=strtotime($to);$ts+=86400) if(in_array((int)date('N',$ts),$wd,true) && !isset($hol[date('Y-m-d',$ts)])) $n++;
  return $n;
}

/* ---------- Suivi des dossiers administratifs ---------- */
function hr_alerts(): array {
  [$w,$p]=in_scope('e.agency_id'); $a=[]; $act=" AND e.status<>'Sorti'";
  $row=fn(array $e,string $why,string $when='')=>['id'=>(int)$e['id'],'name'=>$e['name'],'number'=>$e['number'],'why'=>$why,'when'=>$when];
  $sel="SELECT e.*,pe.full_name name FROM employees e JOIN persons pe ON pe.id=e.person_id WHERE 1=1$act$w";
  foreach(q("$sel AND e.contract_end IS NOT NULL AND e.contract_end<=CURDATE()+INTERVAL 30 DAY ORDER BY e.contract_end",$p)->fetchAll() as $e) $a[]=$row($e,$e['contract_end']<date('Y-m-d')?'Contrat échu':'Fin de contrat sous 30 jours',$e['contract_end']);
  foreach(q("$sel AND e.id_expires IS NOT NULL AND e.id_expires<=CURDATE()+INTERVAL 30 DAY ORDER BY e.id_expires",$p)->fetchAll() as $e) $a[]=$row($e,$e['id_expires']<date('Y-m-d')?'Pièce d’identité expirée':'Pièce d’identité expirant sous 30 jours',$e['id_expires']);
  foreach(q("SELECT e.*,pe.full_name name,f.expires_on,f.name fname FROM attachments f JOIN employees e ON e.id=f.employee_id JOIN persons pe ON pe.id=e.person_id WHERE f.expires_on IS NOT NULL AND f.expires_on<=CURDATE()+INTERVAL 30 DAY$act$w ORDER BY f.expires_on",$p)->fetchAll() as $e) $a[]=$row($e,"Document « {$e['fname']} » ".($e['expires_on']<date('Y-m-d')?'expiré':'expirant sous 30 jours'),$e['expires_on']);
  foreach(q("$sel AND NOT EXISTS(SELECT 1 FROM attachments f WHERE f.employee_id=e.id AND f.kind='contrat') AND e.contract_type NOT IN('Journalier','Prestataire')",$p)->fetchAll() as $e) $a[]=$row($e,'Contrat signé non classé');
  foreach(q("$sel AND (e.enroll_no IS NULL OR e.shift_id IS NULL)",$p)->fetchAll() as $e) $a[]=$row($e,$e['enroll_no']===null?'Pas de numéro d’enrôlement (pointage impossible)':'Pas d’horaire (retards et absences non calculés)');
  return $a;
}

/* ---------- Rapports ---------- */
function hr_sections(string $from,string $to,array $f,array $want): array {
  $emps=hr_employees($f+['active'=>0]); $emps=array_values(array_filter($emps,fn($e)=>$e['hire_date']<=$to && (!$e['end_date']||$e['end_date']>=$from)));
  $C=in_array('effectifs',$want,true)&&count($want)===1?[]:att_compute($emps,$from,$to); $out=[]; $m=fn($v)=>hr_minutes((int)$v);
  foreach($want as $k) switch($k){
    case 'mensuel': $out[$k]=['head'=>['Matricule','Employé','Département','Jours ouvrés','Présences','Absences','Congés','Retards','Minutes de retard','Temps travaillé','Heures sup','Anomalies'],'money'=>[],
      'rows'=>array_map(fn($c)=>[$c['emp']['number'],$c['emp']['name'],$c['emp']['dept']??'—',$c['tot']['workdays'],$c['tot']['present'],$c['tot']['absent'],$c['tot']['leave'],$c['tot']['late_count'],$c['tot']['late'],$m($c['tot']['worked']),$m($c['tot']['overtime']),$c['tot']['anomalies']],array_values($C))]; break;
    case 'departements': $g=[]; foreach($C as $c){ $k2=$c['emp']['dept']??'Sans département'; $g[$k2]??=['n'=>0,'workdays'=>0,'present'=>0,'absent'=>0,'leave'=>0,'late_count'=>0,'worked'=>0,'overtime'=>0];
        $g[$k2]['n']++; foreach(['workdays','present','absent','leave','late_count','worked','overtime'] as $x) $g[$k2][$x]+=$c['tot'][$x]; } ksort($g);
      $out[$k]=['head'=>['Département','Employés','Jours ouvrés','Présences','Absences','Taux d’absence','Congés','Retards','Temps travaillé','Heures sup'],'money'=>[],
        'rows'=>array_map(fn($d,$v)=>[$d,$v['n'],$v['workdays'],$v['present'],$v['absent'],$v['workdays']?number_format($v['absent']/$v['workdays']*100,1,',',' ').' %':'—',$v['leave'],$v['late_count'],$m($v['worked']),$m($v['overtime'])],array_keys($g),$g)]; break;
    case 'retards': case 'absences': case 'heures_sup': $rows=[];
      foreach($C as $c) foreach($c['days'] as $date=>$d){
        if($k==='retards' && $d['late']) $rows[]=[$date,$c['emp']['number'],$c['emp']['name'],$c['emp']['dept']??'—',$d['in'],$d['late'].' min'];
        if($k==='absences' && $d['status']==='Absent') $rows[]=[$date,$c['emp']['number'],$c['emp']['name'],$c['emp']['dept']??'—','Absence non justifiée'];
        if($k==='absences' && $d['status']==='Congé') $rows[]=[$date,$c['emp']['number'],$c['emp']['name'],$c['emp']['dept']??'—','Congé / absence justifiée'];
        if($k==='heures_sup' && $d['overtime']) $rows[]=[$date,$c['emp']['number'],$c['emp']['name'],$c['emp']['dept']??'—',($d['in']??'').' – '.($d['out']??''),$m($d['overtime'])]; }
      usort($rows,fn($a,$b)=>strcmp($a[0],$b[0])?:strcmp($a[2],$b[2]));
      $out[$k]=['head'=>$k==='retards'?['Jour','Matricule','Employé','Département','Arrivée','Retard']:($k==='absences'?['Jour','Matricule','Employé','Département','Nature']:['Jour','Matricule','Employé','Département','Présence','Heures sup']),'money'=>[],'rows'=>$rows]; break;
    case 'effectifs': $g=[]; foreach($emps as $e){ $key=($e['dept']??'Sans département').'|'.$e['status'].'|'.($e['contract_type']??'—'); $g[$key]=($g[$key]??0)+1; } ksort($g);
      $out[$k]=['head'=>['Département','Statut','Contrat','Employés'],'money'=>[],'rows'=>array_map(fn($key,$n)=>[...explode('|',$key),$n],array_keys($g),$g)]; break;
  }
  foreach($out as $k=>&$s) $s['title']=HR_SECTIONS[$k]; unset($s);
  return $out;
}
/** Export CSV (séparateur ;, UTF-8 avec BOM pour Excel) : une section par bloc. */
function export_csv(string $title,array $sections,string $filename): never {
  header('Content-Type: text/csv; charset=UTF-8'); header("Content-Disposition: attachment; filename=\"$filename.csv\"");
  $o=fopen('php://output','w'); fwrite($o,"\xEF\xBB\xBF"); fputcsv($o,[$title],';');
  foreach($sections as $s){ fputcsv($o,[],';'); fputcsv($o,[$s['title']],';'); fputcsv($o,$s['head'],';'); foreach($s['rows'] as $r) fputcsv($o,array_map(fn($v)=>!is_scalar($v)?'':(is_string($v)&&!is_numeric($v)&&preg_match('/^[=+\-@\t\r]/',$v)?"'$v":(string)$v),array_values($r)),';'); }   // une saisie « =… » ne devient jamais une formule
  fclose($o); exit;
}
function hr_nav(): array {
  return array_filter(['hr'=>['Tableau de bord RH',can('hr.view')],'employees'=>['Personnel',can('hr.view')],'attendance'=>['Présences',can('hr.view')],
    'leaves'=>['Congés et absences',can('hr.view')],'att_corrections'=>['Corrections de pointage',can('hr.view')],'att_import'=>['Import des pointages',can('attendance.import')],
    'hr_sheets'=>['Feuilles de présence',can('hr.view')],'hr_reports'=>['Rapports RH',can('hr.view')],'hr_settings'=>['Horaires et paramètres',can('hr.settings')]],fn($x)=>$x[1]);
}
