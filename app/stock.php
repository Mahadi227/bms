<?php
/* Espace stock / magasinier (020) : grand livre unique stock_movements, valorisation au coût moyen pondéré (CMP),
   lots tracés (n° et péremption saisis à la réception), alertes de seuil. Toute variation de quantité passe par stock_move(). */
const MAT_KINDS=['Matière première','Produit fini','Consommable','Fourniture'];
const RCPT_SOURCES=['Fournisseur','Retour','Production','Autre'];
const MOVE_KINDS=['entrée'=>'Entrée','sortie'=>'Sortie','ajustement'=>'Ajustement','inventaire'=>'Inventaire'];
const ADJ_LABELS=['Proposé'=>'En attente d’approbation','Approuvé'=>'Approuvé','Refusé'=>'Refusé'];
const INV_LABELS=['En cours'=>'Comptage en cours','Soumis'=>'En attente de validation','Validé'=>'Validé','Refusé'=>'Refusé (à recompter)','Annulé'=>'Annulé'];

function has_stock_v2(): bool { return has_production() && has_col('stock_movements','balance_after'); }   // migration 020
/** Quantité saisie (virgule ou point) arrondie au centième ; null si invalide. */
function stock_qty(mixed $v): ?float { $v=is_string($v)?str_replace([' ',','],['','.'],trim($v)):''; return is_numeric($v)?round((float)$v,2):null; }
function stock_fmt(float|string|null $q): string { $q=(float)$q; return rtrim(rtrim(number_format($q,2,',',' '),'0'),','); }

/**
 * Mouvement de stock unique : à appeler DANS une transaction. Verrouille l'article, refuse un stock négatif,
 * recalcule le CMP sur une entrée valorisée, trace solde et coût, et alerte au franchissement du seuil.
 * @param array $ref receipt_id | adjustment_id | inventory_id | exit_id | lot_number | expiry_date
 * @return float solde après mouvement
 */
function stock_move(int $mid,string $kind,float $delta,string $reason,array $ref=[],?float $cost=null): float {
  global $db;
  if(!$db->inTransaction()) throw new LogicException('stock_move hors transaction');
  $m=q('SELECT id,code,name,unit,stock,min_stock,avg_cost,active FROM materials WHERE id=? FOR UPDATE',[$mid])->fetch();
  if(!$m) throw new DomainException('Article introuvable.');
  $before=(float)$m['stock']; $after=round($before+$delta,2); $avg=(float)$m['avg_cost'];
  if($after<0) throw new DomainException("Stock insuffisant pour {$m['code']} (".stock_fmt($before)." {$m['unit']} disponibles).");
  if($kind==='entrée' && $delta>0 && $cost!==null && $cost>=0) $avg=$before>0?round(($before*$avg+$delta*$cost)/$after,2):round($cost,2);   // CMP
  q('UPDATE materials SET stock=?,avg_cost=? WHERE id=?',[$after,$avg,$mid]);
  $cols=['material_id'=>$mid,'kind'=>$kind,'qty'=>$delta,'reason'=>mb_substr($reason,0,255),'user_id'=>uid(),'unit_cost'=>$kind==='entrée'&&$cost!==null?$cost:$avg,'balance_after'=>$after];
  foreach(['receipt_id','adjustment_id','inventory_id','exit_id','lot_number','expiry_date'] as $k) if(isset($ref[$k])&&$ref[$k]!=='') $cols[$k]=$ref[$k];
  q('INSERT INTO stock_movements('.implode(',',array_keys($cols)).') VALUES('.qmarks($cols).')',array_values($cols));
  $min=(float)$m['min_stock'];
  if($delta<0 && (($after<=0 && $before>0) || ($min>0 && $after<=$min && $before>$min))){
    $msg=$after<=0?"Rupture de stock : {$m['code']} {$m['name']}":"Stock sous le seuil : {$m['code']} {$m['name']} (".stock_fmt($after).' '.$m['unit'].', seuil '.stock_fmt($min).')';
    notify(array_keys(users_with('stock.manage')+users_with('stock.receive')),$msg,"material&id=$mid");
    audit('stock.alert',$msg);
  }
  return $after;
}
/** Articles en alerte : rupture (stock ≤ 0) ou sous le seuil minimum. */
function stock_alerts(int $limit=50): array {
  return q("SELECT m.id,m.code,m.name,m.unit,m.stock,m.min_stock,c.name category,IF(m.stock<=0,'Rupture','Sous le seuil') level FROM materials m LEFT JOIN material_categories c ON c.id=m.category_id
    WHERE m.active=1 AND (m.stock<=0 OR (m.min_stock>0 AND m.stock<=m.min_stock)) ORDER BY m.stock<=0 DESC,m.stock/NULLIF(m.min_stock,0),m.code LIMIT $limit")->fetchAll();
}
/** Sous-navigation de l'espace stock, filtrée par permissions (aucun lien vers une page refusée). */
function stock_nav(): array {
  return array_filter([
    'stock'=>['Tableau de bord',true],'materials'=>['Catalogue',true],'stock_moves'=>['Mouvements',true],
    'stock_receipts'=>['Réceptions',can('stock.receive')||can('stock.manage')],
    'stock_exits'=>['Demandes et bons de sortie',has_stock_requests()],
    'stock_adjustments'=>['Ajustements',can('stock.adjust')||can('stock.adjust_approve')],
    'inventories'=>['Inventaires',can('stock.adjust')||can('stock.adjust_approve')],
    'stock_reports'=>['Rapports',true],
    'stock_settings'=>['Catégories, unités, fournisseurs',can('stock.manage')||can('stock.receive')]],fn($x)=>$x[1]);
}
