<?php
/* Espace « Responsable de département » (migration 025) : périmètre = département de l'utilisateur (users.department_id) dans son agence.
   Droit : permission dept.supervise (jamais un nom de rôle). Sans département rattaché, aucun droit départemental.
   Les actions passent par les moteurs existants (étapes et signalements de production, demandes de sortie) : ce fichier ne fournit que le périmètre. */

/** Département supervisé par l'utilisateur connecté, 0 s'il n'en supervise aucun. */
function dept_mine(): int { $u=user(); return $u && can('dept.supervise') ? (int)($u['department_id']??0) : 0; }

/** L'élément (département, agence) est-il dans le périmètre départemental de l'utilisateur ? Agence : la sienne, sauf vue consolidée. */
function dept_supervises(?int $dep,?int $agency): bool {
  $d=dept_mine(); if(!$d || (int)$dep!==$d) return false;
  return in_scope()[0]==='' || (int)$agency===(int)user()['agency_id'];
}

/** Filtre SQL du périmètre départemental sur une table aliasée ($a.department_id, $a.agency_id) ; [' AND 0',[]] hors périmètre. */
function dept_scope_sql(string $a): array {
  $d=dept_mine(); if(!$d) return [' AND 0',[]];
  [$w,$p]=in_scope("$a.agency_id");
  return [" AND $a.department_id=?$w",[$d,...$p]];
}

/** Membres actifs du département (même agence, sauf vue consolidée), éventuellement limités à une permission : [id => nom]. */
function dept_members(int $dep,?string $perm=null): array {
  if(!$dep) return [];
  [$w,$p]=in_scope('u.agency_id');
  $rows=q("SELECT u.id,u.name FROM users u WHERE u.active=1 AND u.department_id=?$w ORDER BY u.name",[$dep,...$p])->fetchAll(PDO::FETCH_KEY_PAIR);
  return $perm===null?$rows:array_intersect_key($rows,users_with($perm));
}

/** Responsables de département (dept.supervise) d'un département et d'une agence, pour les notifications. */
function dept_supervisors(int $dep,int $agency): array {
  if(!$dep) return [];
  $ids=notify_perm('dept.supervise',$agency); if(!$ids) return [];
  return array_map('intval',q('SELECT id FROM users WHERE active=1 AND department_id=? AND id IN('.qmarks($ids).')',[$dep,...$ids])->fetchAll(PDO::FETCH_COLUMN));
}
