<?php /* Pied commun : identifiants légaux de l'entreprise (Paramètres). */ $legal=array_filter([setting('company.email')!==''?'E-mail '.setting('company.email'):'',setting('company.rccm')!==''?setting('company.rccm'):'',setting('company.nif')!==''?'NIF '.setting('company.nif'):'']); ?>
<?php if($legal): ?><footer class="paper-foot"><?=e(implode(' · ',$legal))?></footer><?php endif ?>
