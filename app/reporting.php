<?php
/* Données de pilotage et exports, partagés par les modules direction, reports, customers, cash et reception. */
const Q_PENDING=['Brouillon','Devis envoyé'];
const Q_ORDERS=['Commande confirmée','En cours','Contrôle','Prête'];
const Q_DONE=['Livrée','Terminée'];
const Q_REFUSED='Refusé';
const STALE_DAYS=7;
/** Sources demandées par le cahier des charges qui n'existent pas encore dans BMS (feuille de route du README). */
const MISSING_SOURCES=['Situation de trésorerie'=>'phase 4 (trésorerie)',
  'Présences et absences'=>'phase 9 (RH) : les terminaux sont configurés, aucun pointage n’est encore reçu','Rapports RH'=>'phase 9 (RH)'];

function qmarks(array $a): string { return implode(',',array_fill(0,count($a),'?')); }
function q_accepted(): array { return array_slice(QUOTE_STATUSES,2); }
function scope_all(): bool { return is_super()||can('scope.all'); }
/** Agence filtrée : 0 = toutes (vue consolidée), sinon l'agence de l'utilisateur sans scope.all. */
function rep_agency(): int { return scope_all()?(int)get('agency'):(int)user()['agency_id']; }
function rep_period(): array {
  $d=fn($k,$def)=>preg_match('/^\d{4}-\d{2}-\d{2}$/',get($k))&&strtotime(get($k))?get($k):$def;
  $from=$d('from',date('Y-m-01')); $to=$d('to',date('Y-m-d')); if($from>$to) [$from,$to]=[$to,$from];
  $days=(int)round((strtotime($to)-strtotime($from))/86400)+1;
  $pto=date('Y-m-d',strtotime("$from -1 day")); $pfrom=date('Y-m-d',strtotime("$pto -".($days-1).' day'));
  return compact('from','to','pfrom','pto','days');
}
/** Fragment SQL « période + agence » pour une table aliasée. */
function rep_w(string $a,string $from,string $to,int $ag): array {
  $w=" AND $a.created_at>=? AND $a.created_at<?+INTERVAL 1 DAY"; $p=[$from,$to];
  if($ag){ $w.=" AND $a.agency_id=?"; $p[]=$ag; }
  return [$w,$p];
}
function pct(float $a,float $b): string { return $b?($a>=$b?'+':'').number_format(($a-$b)/$b*100,1,',',' ').' %':($a?'nouveau':'—'); }
function has_payments(): bool { return has_finance(); }
/** Encaissements validés (moteur financier 007), exposés comme « s » avec la colonne total pour les agrégats. */
const ENC="(SELECT id,agency_id,user_id,method,amount total,created_at,quote_id,sale_id,cash_session_id FROM payments WHERE status='Validé')";
const VSALES="(SELECT * FROM sales WHERE status='Validée')";

function rep_kpis(string $from,string $to,int $ag): array {
  [$w,$p]=rep_w('s',$from,$to,$ag); [$wq,$pq]=rep_w('q',$from,$to,$ag);
  $s=q('SELECT COALESCE(SUM(total),0) ca FROM '.ENC." s WHERE 1=1$w",$p)->fetch();
  $v=q('SELECT COUNT(*) n,COALESCE(SUM(total),0) t FROM '.VSALES." s WHERE 1=1$w",$p)->fetch();
  [$wm,$pm]=rep_w('m',$from,$to,0); if($ag){ $wm.=' AND cs.agency_id=?'; $pm[]=$ag; }
  $dep=(int)q("SELECT COALESCE(SUM(".cash_out_amount()."),0) FROM cash_movements m JOIN cash_sessions cs ON cs.id=m.cash_session_id WHERE m.kind='depense' AND m.status IN(".CASH_OUT_DONE.")$wm",$pm)->fetchColumn();
  $acc=q_accepted();
  $d=q("SELECT COUNT(*) n,COALESCE(SUM(total),0) val,SUM(status IN(".qmarks($acc).")) acc,COALESCE(SUM(CASE WHEN status IN(".qmarks($acc).") THEN total END),0) acc_val,SUM(status=?) ref,SUM(status IN(".qmarks(Q_PENDING).")) pend FROM quotes q WHERE 1=1$wq",[...$acc,...$acc,Q_REFUSED,...Q_PENDING,...$pq])->fetch();
  return ['ca'=>(int)$s['ca'],'ventes'=>(int)$v['n'],'ventes_val'=>(int)$v['t'],'panier'=>$v['n']?intdiv((int)$v['t'],(int)$v['n']):0,'depenses'=>$dep,
    'devis'=>(int)$d['n'],'devis_val'=>(int)$d['val'],'acceptes'=>(int)$d['acc'],'acceptes_val'=>(int)$d['acc_val'],'refuses'=>(int)$d['ref'],'attente'=>(int)$d['pend'],
    'taux'=>($d['acc']+$d['ref'])?round($d['acc']/($d['acc']+$d['ref'])*100,1):null];
}
/** Créances : devis acceptés et ventes comptoir validées, moins les encaissements validés. */
function rep_receivables(int $ag): ?array {
  if(!has_payments()) return null;
  $acc=q_accepted(); $w=$ag?' AND q.agency_id=?':''; $p=$ag?[$ag]:[];
  $r=q("SELECT COUNT(*) n,COALESCE(SUM(q.total-COALESCE(pd.paid,0)),0) due FROM quotes q LEFT JOIN ".paid_by_sql('quote_id')." pd ON pd.quote_id=q.id WHERE q.status IN(".qmarks($acc).") AND q.total>COALESCE(pd.paid,0)$w",[...$acc,...$p])->fetch();
  $s=q("SELECT COUNT(*) n,COALESCE(SUM(s.total-COALESCE(pd.paid,0)),0) due FROM sales s LEFT JOIN ".paid_by_sql('sale_id')." pd ON pd.sale_id=s.id WHERE s.status='Validée' AND s.total>COALESCE(pd.paid,0)".str_replace('q.','s.',$w),$p)->fetch();
  return ['n'=>(int)$r['n']+(int)$s['n'],'due'=>(int)$r['due']+(int)$s['due']];
}
/** Alertes : retards (commandes sans mouvement), devis en attente anciens, anomalies de tarification. */
function rep_alerts(int $ag): array {
  $al=[]; $w=$ag?' AND q.agency_id=?':''; $p=$ag?[$ag]:[];
  $last="GREATEST(q.created_at,COALESCE((SELECT MAX(l.created_at) FROM audit_log l WHERE l.action='quote.status' AND l.details LIKE CONCAT('#',q.id,' %')),q.created_at))";
  foreach(q("SELECT q.id,q.status,c.name,DATEDIFF(NOW(),$last) age FROM quotes q JOIN customers c ON c.id=q.customer_id WHERE q.status IN(".qmarks(Q_ORDERS).")$w HAVING age>=? ORDER BY age DESC LIMIT 20",[...Q_ORDERS,...$p,STALE_DAYS])->fetchAll() as $x)
    $al[]=['Retard',"Commande DV-".str_pad((string)$x['id'],3,'0',STR_PAD_LEFT)." ({$x['name']}) bloquée « {$x['status']} » depuis {$x['age']} jours","quote&id={$x['id']}"];
  foreach(q("SELECT q.id,c.name,DATEDIFF(NOW(),q.created_at) age FROM quotes q JOIN customers c ON c.id=q.customer_id WHERE q.status IN(".qmarks(Q_PENDING).")$w AND q.created_at<NOW()-INTERVAL ? DAY ORDER BY q.id LIMIT 20",[...Q_PENDING,...$p,STALE_DAYS])->fetchAll() as $x)
    $al[]=['Relance',"Devis DV-".str_pad((string)$x['id'],3,'0',STR_PAD_LEFT)." ({$x['name']}) sans réponse depuis {$x['age']} jours","quote&id={$x['id']}"];
  if(has_production()) foreach(q("SELECT p.id,p.number,p.due_date,p.status,DATEDIFF(CURDATE(),p.due_date) age FROM productions p WHERE ".prod_late_sql().($ag?' AND p.agency_id=?':'').' ORDER BY p.due_date LIMIT 20',$p)->fetchAll() as $x)
    $al[]=['Retard',"Bon de production {$x['number']} en retard de {$x['age']} jour(s) (échéance {$x['due_date']}, « {$x['status']} »)","production&id={$x['id']}"];
  if(has_production()) foreach(q('SELECT code,name,stock+0 s,unit FROM materials WHERE active=1 AND min_stock>0 AND stock<=min_stock LIMIT 20')->fetchAll() as $x) $al[]=['Stock',"Stock bas : {$x['code']} {$x['name']} ({$x['s']} {$x['unit']})",'stock'];
  foreach(q('SELECT name FROM services WHERE active=1 AND unit_price=0')->fetchAll(PDO::FETCH_COLUMN) as $n) $al[]=['Anomalie',"Prestation active à 0 FCFA : $n",'services'];
  foreach(q("SELECT s.id,s.total FROM sales s WHERE s.status='Validée' AND s.total=0 AND s.created_at>NOW()-INTERVAL 30 DAY".($ag?' AND s.agency_id=?':'').' LIMIT 10',$p)->fetchAll() as $x) $al[]=['Anomalie',"Vente #{$x['id']} enregistrée à 0 FCFA",null];
  return $al;
}

/** Sections de rapport : ['title','head','rows','money'=>index des colonnes en FCFA]. Format unique pour HTML, Excel et PDF. */
const REPORT_SECTIONS=['synthese'=>'Synthèse et comparaison de périodes','jours'=>'Chiffre d’affaires par jour','activites'=>'Performance par service (prestation)','departements'=>'Performance par département','agences'=>'Performance par agence','commerciaux'=>'Performance des commerciaux','caisses'=>'Encaissements par caissier et mode','validations'=>'Historique des validations'];
function rep_sections(array $P,int $ag,array $want): array {
  $out=[]; [$w,$p]=rep_w('s',$P['from'],$P['to'],$ag); [$wq,$pq]=rep_w('q',$P['from'],$P['to'],$ag); $acc=q_accepted();
  foreach($want as $k) switch($k){
    case 'synthese':
      $a=rep_kpis($P['from'],$P['to'],$ag); $b=rep_kpis($P['pfrom'],$P['pto'],$ag); $rows=[];
      foreach(['ca'=>'Encaissements','ventes'=>'Ventes comptoir validées','ventes_val'=>'Valeur des ventes comptoir','panier'=>'Panier moyen','depenses'=>'Dépenses de caisse approuvées','devis'=>'Devis créés','devis_val'=>'Valeur des devis créés','acceptes'=>'Devis acceptés','acceptes_val'=>'Valeur des devis acceptés','refuses'=>'Devis refusés','attente'=>'Devis en attente'] as $i=>$l)
        $rows[]=[$l,$a[$i],$b[$i],pct($a[$i],$b[$i])];
      $rows[]=['Taux d’acceptation (%)',$a['taux']??'—',$b['taux']??'—',''];
      $out[$k]=['head'=>['Indicateur',"Période {$P['from']} → {$P['to']}","Précédente {$P['pfrom']} → {$P['pto']}",'Variation'],'rows'=>$rows,'money'=>[]]; break;
    case 'jours':
      $out[$k]=['head'=>['Jour','Encaissements','Espèces','Mobile Money','Autres moyens','Total encaissé'],'money'=>[2,3,4,5],'rows'=>array_map('array_values',q("SELECT DATE(s.created_at) d,COUNT(*),SUM(CASE WHEN method='Espèces' THEN total ELSE 0 END),SUM(CASE WHEN method='Mobile Money' THEN total ELSE 0 END),SUM(CASE WHEN method NOT IN('Espèces','Mobile Money') THEN total ELSE 0 END),SUM(total) FROM ".ENC." s WHERE 1=1$w GROUP BY d ORDER BY d",$p)->fetchAll())]; break;
    case 'activites':
      $pp=rep_w('s',$P['pfrom'],$P['pto'],$ag);
      $out[$k]=['head'=>['Prestation','Qté vendue','CA caisse','CA période précédente','Variation','Qté en devis acceptés','Valeur devis acceptés'],'money'=>[2,3,6],
        'rows'=>array_map(fn($x)=>[$x['name'],(int)$x['qty'],(int)$x['ca'],(int)$x['ca_prev'],pct((float)$x['ca'],(float)$x['ca_prev']),(int)$x['dq'],(int)$x['dv']],q("SELECT v.name,
          (SELECT COALESCE(SUM(i.qty),0) FROM sale_items i JOIN sales s ON s.id=i.sale_id AND s.status='Validée' WHERE i.service_id=v.id$w) qty,
          (SELECT COALESCE(SUM(i.qty*i.unit_price),0) FROM sale_items i JOIN sales s ON s.id=i.sale_id AND s.status='Validée' WHERE i.service_id=v.id$w) ca,
          (SELECT COALESCE(SUM(i.qty*i.unit_price),0) FROM sale_items i JOIN sales s ON s.id=i.sale_id AND s.status='Validée' WHERE i.service_id=v.id{$pp[0]}) ca_prev,
          (SELECT COALESCE(SUM(i.qty),0) FROM quote_items i JOIN quotes q ON q.id=i.quote_id WHERE i.service_id=v.id AND q.status IN(".qmarks($acc).")$wq) dq,
          (SELECT COALESCE(SUM(i.qty*i.unit_price),0) FROM quote_items i JOIN quotes q ON q.id=i.quote_id WHERE i.service_id=v.id AND q.status IN(".qmarks($acc).")$wq) dv
          FROM services v ORDER BY ca DESC,v.name",[...$p,...$p,...$pp[1],...$acc,...$pq,...$acc,...$pq])->fetchAll())]; break;
    case 'departements':
      $out[$k]=['head'=>['Département','Agents','Ventes comptoir','Encaissements','Devis créés','Devis acceptés'],'money'=>[3],
        'rows'=>array_map('array_values',q("SELECT COALESCE(d.name,'Sans département') n,COUNT(DISTINCT u.id),
          (SELECT COUNT(*) FROM ".VSALES." s JOIN users x ON x.id=s.user_id WHERE x.department_id<=>d.id$w),
          (SELECT COALESCE(SUM(s.total),0) FROM ".ENC." s JOIN users x ON x.id=s.user_id WHERE x.department_id<=>d.id$w),
          (SELECT COUNT(*) FROM quotes q JOIN users x ON x.id=q.user_id WHERE x.department_id<=>d.id$wq),
          (SELECT COUNT(*) FROM quotes q JOIN users x ON x.id=q.user_id WHERE x.department_id<=>d.id AND q.status IN(".qmarks($acc).")$wq)
          FROM users u LEFT JOIN departments d ON d.id=u.department_id GROUP BY d.id,d.name ORDER BY 4 DESC",[...$p,...$p,...$pq,...$acc,...$pq])->fetchAll())]; break;
    case 'agences':
      $out[$k]=['head'=>['Agence','Ventes comptoir','Encaissements','Devis créés','Devis acceptés'],'money'=>[2],
        'rows'=>array_map('array_values',q("SELECT a.name,(SELECT COUNT(*) FROM ".VSALES." s WHERE s.agency_id=a.id$w),(SELECT COALESCE(SUM(total),0) FROM ".ENC." s WHERE s.agency_id=a.id$w),
          (SELECT COUNT(*) FROM quotes q WHERE q.agency_id=a.id$wq),(SELECT COUNT(*) FROM quotes q WHERE q.agency_id=a.id AND q.status IN(".qmarks($acc).")$wq) FROM agencies a".($ag?' WHERE a.id=?':'').' ORDER BY 3 DESC',[...$p,...$p,...$pq,...$acc,...$pq,...($ag?[$ag]:[])])->fetchAll())]; break;
    case 'commerciaux': // attribution au commercial affecté, sinon à l'auteur du devis
      $req=has_payments()?'(SELECT COUNT(*) FROM requests r WHERE r.assigned_to=u.id AND r.created_at>=? AND r.created_at<?+INTERVAL 1 DAY)':'(0*?*0+0*LENGTH(?))';
      $out[$k]=['head'=>['Commercial','Demandes reçues','Devis créés','Valeur des devis','Acceptés','Refusés','Taux d’acceptation','Valeur acceptée'],'money'=>[3,7],
        'rows'=>array_map(fn($x)=>[$x['name'],(int)$x['req'],(int)$x['n'],(int)$x['val'],(int)$x['acc'],(int)$x['ref'],($x['acc']+$x['ref'])?round($x['acc']/($x['acc']+$x['ref'])*100,1).' %':'—',(int)$x['accval']],
        q("SELECT u.name,$req req,COUNT(q.id) n,COALESCE(SUM(q.total),0) val,COALESCE(SUM(q.status IN(".qmarks($acc).")),0) acc,COALESCE(SUM(q.status=?),0) ref,COALESCE(SUM(CASE WHEN q.status IN(".qmarks($acc).") THEN q.total END),0) accval
          FROM users u JOIN quotes q ON COALESCE(".(has_payments()?'q.assigned_to,':'')."q.user_id)=u.id WHERE 1=1$wq GROUP BY u.id,u.name ORDER BY accval DESC",[$P['from'],$P['to'],...$acc,Q_REFUSED,...$acc,...$pq])->fetchAll())]; break;
    case 'caisses':
      $out[$k]=['head'=>['Caissier','Agence','Mode','Encaissements','Montant'],'money'=>[4],
        'rows'=>array_map('array_values',q("SELECT u.name,a.name ag,s.method,COUNT(*),SUM(s.total) FROM ".ENC." s JOIN users u ON u.id=s.user_id JOIN agencies a ON a.id=s.agency_id WHERE 1=1$w GROUP BY u.id,u.name,a.name,s.method ORDER BY u.name,s.method",$p)->fetchAll())]; break;
    case 'validations':
      [$wl,$pl]=rep_w('l',$P['from'],$P['to'],0); if($ag){ $wl.=' AND u.agency_id=?'; $pl[]=$ag; }
      $out[$k]=['head'=>['Date','Utilisateur','Opération','Détail'],'money'=>[],
        'rows'=>array_map('array_values',q("SELECT l.created_at,COALESCE(u.name,'—'),l.action,l.details FROM audit_log l LEFT JOIN users u ON u.id=l.user_id WHERE (l.action LIKE 'quote.%' OR l.action LIKE 'service.%' OR l.action LIKE 'payment.%' OR l.action LIKE 'role.%' OR l.action LIKE 'sale.%' OR l.action LIKE 'cash.%' OR l.action LIKE 'invoice.create')$wl ORDER BY l.id DESC LIMIT 500",$pl)->fetchAll())]; break;
  }
  foreach($out as $k=>&$s) $s['title']=REPORT_SECTIONS[$k];
  return $out;
}
function cell_text(mixed $v,bool $money): string { return $money&&is_numeric($v)?fcfa($v):(is_int($v)?number_format($v,0,',',' '):(string)$v); }

/* ---- Export Excel (XLSX natif via ZipArchive) ---- */
function export_xlsx(string $title,array $sections,string $filename): never {
  $x=fn($s)=>htmlspecialchars((string)$s,ENT_XML1|ENT_QUOTES,'UTF-8');
  $col=function(int $i): string { $s=''; for($i++;$i>0;$i=intdiv($i-1,26)) $s=chr(65+($i-1)%26).$s; return $s; };
  $tmp=tempnam(sys_get_temp_dir(),'xlsx'); $z=new ZipArchive(); $z->open($tmp,ZipArchive::OVERWRITE);
  $sheets=''; $rels=''; $ct=''; $n=0;
  foreach($sections as $s){
    $n++; $rows=[[$s['title']],[$title],[],$s['head'],...$s['rows']]; $xml='';
    foreach($rows as $ri=>$row){ $xml.='<row r="'.($ri+1).'">'; foreach(array_values($row) as $ci=>$v){ $ref=$col($ci).($ri+1);
      $xml.=(is_int($v)||is_float($v))?"<c r=\"$ref\"".($ri===3?' s="1"':'')."><v>$v</v></c>":"<c r=\"$ref\" t=\"inlineStr\"".(($ri===3||$ri===0)?' s="1"':'')."><is><t xml:space=\"preserve\">".$x($v).'</t></is></c>'; } $xml.='</row>'; }
    $z->addFromString("xl/worksheets/sheet$n.xml",'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols><col min="1" max="1" width="34" customWidth="1"/><col min="2" max="12" width="20" customWidth="1"/></cols><sheetData>'.$xml.'</sheetData></worksheet>');
    $name=$x(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/','',$s['title']),0,31));
    $sheets.="<sheet name=\"$name\" sheetId=\"$n\" r:id=\"rId$n\"/>"; $rels.="<Relationship Id=\"rId$n\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$n.xml\"/>";
    $ct.="<Override PartName=\"/xl/worksheets/sheet$n.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
  }
  $rels.='<Relationship Id="rIdS" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
  $z->addFromString('[Content_Types].xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$ct.'</Types>');
  $z->addFromString('_rels/.rels','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
  $z->addFromString('xl/workbook.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$sheets.'</sheets></workbook>');
  $z->addFromString('xl/_rels/workbook.xml.rels','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');
  $z->addFromString('xl/styles.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>');
  $z->close();
  header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); header("Content-Disposition: attachment; filename=\"$filename.xlsx\""); header('Content-Length: '.filesize($tmp));
  readfile($tmp); unlink($tmp); exit;
}

/* ---- Export PDF natif (Helvetica, A4 paysage, pagination) ---- */
function pdf_txt(string $s): string { $s=strtr($s,['→'=>'->','’'=>"'",' '=>' ',' '=>' ','…'=>'...']); $s=@iconv('UTF-8','CP1252//TRANSLIT//IGNORE',$s); return strtr((string)$s,['\\'=>'\\\\','('=>'\\(',')'=>'\\)',"\r"=>'',"\n"=>' ']); }
/* $onePage : document court (bon de production) mis en page sur une hauteur illimitée puis réduit à l'échelle pour tenir sur une seule page ;
   au-delà d'une réduction de 55 %, retour à la pagination normale pour rester lisible. */
function pdf_doc(string $title,array $sections,bool $onePage=false): string {
  [$W,$H,$M]=[842,595,36]; $pH=$H; if($onePage) $H=100000; $pages=[]; $c=''; $y=0;
  $newPage=function() use(&$pages,&$c,&$y,$H,$M,$W,$title){ if($c!=='') $pages[]=$c; $y=$H-$M; $c="BT /F2 9 Tf $M ".($M-14)." Td (".pdf_txt($title.' - page '.(count($pages)+1)).") Tj ET\n"; };
  $line=function(string $t,float $x,int $size,bool $bold) use(&$c,&$y){ $c.='BT /F'.($bold?2:1)." $size Tf $x $y Td (".pdf_txt($t).") Tj ET\n"; };
  $newPage(); $line($title,$M,16,true); $y-=26;
  foreach($sections as $s){
    $cols=count($s['head']); $wd=($W-2*$M)/max(1,$cols); $first=min($wd*1.6,($W-2*$M)*0.4); $rest=$cols>1?($W-2*$M-$first)/($cols-1):0;
    $xs=[$M]; for($i=1;$i<$cols;$i++) $xs[$i]=$M+$first+($i-1)*$rest; $maxc=fn($i)=>(int)((($i===0?$first:$rest)-6)/4.6);
    if($y<$M+60) $newPage(); $y-=6; $line($s['title'],$M,12,true); $y-=18;
    $head=function() use($s,$xs,$line,&$y,&$c,$M,$W,$maxc){ foreach($s['head'] as $i=>$h) $line(mb_strimwidth((string)$h,0,$maxc($i),'…'),$xs[$i],8,true); $y-=4; $c.="0.6 w $M $y m ".($W-$M)." $y l S\n"; $y-=11; };
    $head();
    if(!$s['rows']){ $line('Aucune donnée sur la période.',$M,9,false); $y-=14; }
    foreach($s['rows'] as $r){ if($y<$M+14){ $newPage(); $head(); } foreach(array_values($r) as $i=>$v) $line(mb_strimwidth(cell_text($v,in_array($i,$s['money'],true)),0,$maxc($i),'…'),$xs[$i],8,false); $y-=12; }
    $y-=10;
  }
  if($onePage){
    $s=round(min(1,($pH-2*$M)/max(1,$H-$M-$y)),4);
    if($s<0.55 || $pages) return pdf_doc($title,$sections);
    [$foot,$body]=explode("\n",$c,2); $H=$pH;   // pied de page (titre + n° de page) hors réduction
    $c=$foot."\nq $s 0 0 $s ".round($M-$s*$M,2).' '.round($pH-$M-$s*(100000-$M),2)." cm\n$body" ."Q\n";
  }
  $pages[]=$c;
  $obj=['<< /Type /Catalog /Pages 2 0 R >>','',"<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>","<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>"];
  $kids=[]; foreach($pages as $pc){ $obj[]="<< /Length ".strlen($pc)." >>\nstream\n$pc\nendstream"; $cid=count($obj); $obj[]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $W $H] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents $cid 0 R >>"; $kids[]=count($obj).' 0 R'; }
  $obj[1]='<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($kids).' >>';
  $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $off=[];
  foreach($obj as $i=>$o){ $off[]=strlen($pdf); $pdf.=($i+1)." 0 obj\n$o\nendobj\n"; }
  $x=strlen($pdf); $pdf.="xref\n0 ".(count($obj)+1)."\n0000000000 65535 f \n"; foreach($off as $o) $pdf.=sprintf("%010d 00000 n \n",$o);
  return $pdf."trailer\n<< /Size ".(count($obj)+1)." /Root 1 0 R >>\nstartxref\n$x\n%%EOF";
}
function export_pdf(string $title,array $sections,string $filename,bool $inline=false,bool $onePage=false): never {
  $pdf=pdf_doc($title,$sections,$onePage);
  header('Content-Type: application/pdf'); header('Content-Disposition: '.($inline?'inline':'attachment')."; filename=\"$filename.pdf\""); header('Content-Length: '.strlen($pdf));
  echo $pdf; exit;
}
