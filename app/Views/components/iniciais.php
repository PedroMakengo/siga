<?php
/** As iniciais de uma pessoa, ao lado do nome escrito. @var string $nome */
$nomes = preg_match_all('/(?<!\S)\p{L}\S*/u', $nome, $partes) ? $partes[0] : [''];
?>
<span class="conta-iniciais" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($nomes[0], 0, 1) . (count($nomes) > 1 ? mb_substr((string) end($nomes), 0, 1) : ''))) ?></span>
