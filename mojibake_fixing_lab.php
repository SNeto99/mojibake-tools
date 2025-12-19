<?php
// mojibake_lab.php
session_start();

include_once '../libx/SqlPDO.php';

header('Content-Type: text/html; charset=UTF-8');
mb_internal_encoding('UTF-8');

if (!isset($_SESSION['undo'])) $_SESSION['undo'] = [];
if (!isset($_SESSION['redo'])) $_SESSION['redo'] = [];

$texto_atual = $_POST['texto'] ?? '';
$acao        = $_POST['acao'] ?? '';

/**
 * Dicionário reversível baseado na SUA função removerAcentos().
 * Importante: arrays com o MESMO tamanho (a lista original tinha lixo duplicado no fim).
 */
function token_maps(): array {
    $acentos = [
        'À','Á','Â','Ã','Ä','Å','Æ','Ç',
        'È','É','Ê','Ë',
        'Ì','Í','Î','Ï',
        'Ð','Ñ',
        'Ò','Ó','Ô','Õ','Ö','Ø',
        'Ù','Ú','Û','Ü',
        'Ý','Þ','ß',
        'à','á','â','ã','ä','å','æ','ç',
        'è','é','ê','ë',
        'ì','í','î','ï',
        'ð','ñ',
        'ò','ó','ô','õ','ö','ø',
        'ù','ú','û','ü',
        'ý','þ','ÿ'
    ];

    $tokens = [
        'A111A','A122A','A133A','A144A','A155A','A166A','AE121AE','C111C',
        'E111E','E122E','E133E','E144E',
        'I111I','I122I','I133I','I144I',
        'D155D','N111N',
        'O111O','O122O','O133O','O144O','O155O','O166O',
        'U111U','U122U','U133U','U144U',
        'Y111Y','TH121TH','ss111ss',
        'a191a','a192a','a193a','a194a','a195a','a196a','1ae191ae1','c191c',
        'e191e','e192e','e193e','e194e',
        'i191i','i192i','i193i','i194i',
        'd191d','n191n',
        'o191o','o192o','o193o','o194o','o195o','o196o',
        'u191u','u192u','u193u','u194u',
        'y191y','th191th','y192y'
    ];

    if (count($acentos) !== count($tokens)) {
        throw new RuntimeException('Mapa de tokens está desalinhado: ' . count($acentos) . ' vs ' . count($tokens));
    }

    $token_to_char = array_combine($tokens, $acentos);
    $char_to_token = array_combine($acentos, $tokens);

    return [$token_to_char, $char_to_token];
}

function reverter_tokens(string $s): string {
    [$token_to_char, $_] = token_maps();
    return str_replace(array_keys($token_to_char), array_values($token_to_char), $s);
}

function limpar_invisiveis(string $s): string {
    // ZWSP / ZWNJ / ZWJ / BOM (UTF-8)
    $invis = ["\u{200B}", "\u{200C}", "\u{200D}", "\u{FEFF}"];
    $s = str_replace($invis, '', $s);

    // Remove controles comuns exceto \n \r \t
    $s2 = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
    
    return $s2 ?? $s ?? '';
}

/**
 * FIX CP1252->UTF-8 (interpreta os bytes CP1252 como se fossem UTF-8),
 * útil para "â€™" -> "’", "â€œ" -> "“", etc.
 */
function cp1252_as_utf8_once(string $s): string {
    $bytes = @mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
    if ($bytes === false || $bytes === '') return $s;

    if (mb_check_encoding($bytes, 'UTF-8')) return $bytes;
    return $s;
}

/**
 * FIX Latin1->UTF-8 (interpreta bytes ISO-8859-1 como se fossem UTF-8),
 * útil para "EstÃ¡" -> "Está"
 */
function latin1_as_utf8_once(string $s): string {
    $bytes = @mb_convert_encoding($s, 'ISO-8859-1', 'UTF-8');
    if ($bytes === false || $bytes === '') return $s;

    if (mb_check_encoding($bytes, 'UTF-8')) return $bytes;
    return $s;
}

/**
 * Remove '?' SOMENTE se estiver no MEIO de uma palavra (pedido seu).
 * Ex: "Ã?SSICA" -> "ÃSSICA" (aí vira candidato a conserto)
 */
function remover_interrogacao_no_meio(string $s): string {
    // return preg_replace('/(?<=[A-Za-zÀ-ÿ])\?(?=[A-Za-zÀ-ÿ])/u', '', $s) ?? $s;
    return preg_replace('/(?<=.)\?(?=.)/u', '', $s) ?? $s;

}

/**
 * Limpeza de artefatos (minimalista e relativamente segura).
 * Mantive seu fluxo: (1) trocar "Ã(qqr coisa)Â" por "Ã"
 *                  (2) remover ? no meio de palavra
 *                  (3) reduzir "ÃÃÃ" -> "Ã"
 *
 * OBS: isso é “cirúrgico” para os padrões que você mostrou.
 */
function limpar_mojibake_artifacts(string $s): string {
    
    $s = limpar_invisiveis($s);

    // Remove lixo C1 (U+0080..U+009F) que aparece como quadradinhos, , etc.
    $s = preg_replace('/[\x{0080}-\x{009F}]/u', '', $s) ?? $s;

    // 1) "Ã(qqr coisa)Â" -> "Ã"
    // Ex: "Ã,Â", "Ã?Â", "ÃÃ?Â"
    $s = preg_replace('/Ã.{0,1}Â/u', 'Ã', $s) ?? $s;
    $s = preg_replace('/Ã.{0,1}â/u', 'Ã', $s) ?? $s;

    // 2) remover '?' só no meio de palavra
    $s = remover_interrogacao_no_meio($s);

    // 3) reduzir "ÃÃÃ" -> "Ã"
    $s = preg_replace('/Ã{2,}/u', 'Ã', $s) ?? $s;

    $s = preg_replace('/âÃ¬ÃÅ(.*?)âÃ¬Ã/us', "\"$1\"", $s) ?? $s;

    return $s;
}

/**
 * Score por “qualidade” (quanto MENOR, melhor).
 * - Penaliza forte sinais de mojibake: Ã Â â
 * - Penaliza MUITO o replacement char �
 * - Penaliza '?' só quando está no meio de palavra (seu requisito)
 * - Penaliza controles
 */
function mojibake_score(string $s): int {
    $score = 0;

    $score += substr_count($s, "Ã") * 5;
    $score += substr_count($s, "Â") * 5;
    $score += substr_count($s, "â") * 3;

    $score += substr_count($s, "�") * 30;

    $score += preg_match_all('/(?<=[A-Za-zÀ-ÿ])\?(?=[A-Za-zÀ-ÿ])/u', $s) * 10;

    $score += preg_match_all('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $s) * 20;

    return $score;
}

/**
 * Aplica N vezes um "once" e retorna o melhor resultado no meio (por score).
 */
function melhor_por_passes(string $s, callable $fn_once, int $max_passes = 3): array {
    $best = $s;
    $bestScore = mojibake_score($s);
    $bestPass = 0;

    $cur = $s;
    for ($i = 1; $i <= $max_passes; $i++) {
        $new = $fn_once($cur);
        if ($new === $cur) break;
        $cur = $new;

        $sc = mojibake_score($cur);
        if ($sc < $bestScore) {
            $best = $cur;
            $bestScore = $sc;
            $bestPass = $i;
        }
    }

    return [$best, $bestPass, $bestScore];
}

/**
 * Gera múltiplas tentativas e escolhe a melhor por score.
 * Isso resolve exatamente o seu caso:
 * - texto majoritariamente reversível + alguns caracteres perdidos
 * - já foi “ressalvo” mais de uma vez (precisa 2x e/ou ordem diferente)
 */
function melhor_tentativa(string $s): array {
    $cands = [];

    // Base
    $s0 = $s;
    $cands[] = ['raw', $s0, 0];

    // Limpeza leve
    $s_clean = limpar_mojibake_artifacts($s0);
    $cands[] = ['clean', $s_clean, 0];

    // Latin1 1..2
    [$a1, $p1, $_] = melhor_por_passes($s_clean, 'latin1_as_utf8_once', 3);
    $cands[] = ['latin1', $a1, $p1];

    // CP1252 1..2
    [$b1, $p2, $_] = melhor_por_passes($s_clean, 'cp1252_as_utf8_once', 3);
    $cands[] = ['cp1252', $b1, $p2];

    // Ordem invertida: cp1252 -> latin1
    [$c1, $pc1, $_] = melhor_por_passes($s_clean, 'cp1252_as_utf8_once', 3);
    [$c2, $pc2, $_] = melhor_por_passes($c1, 'latin1_as_utf8_once', 3);
    $cands[] = ['cp1252->latin1', $c2, $pc1 + $pc2];

    // Ordem normal: latin1 -> cp1252
    [$d1, $pd1, $_] = melhor_por_passes($s_clean, 'latin1_as_utf8_once', 3);
    [$d2, $pd2, $_] = melhor_por_passes($d1, 'cp1252_as_utf8_once', 3);
    $cands[] = ['latin1->cp1252', $d2, $pd1 + $pd2];

    // 2x “ressalvo”: latin1 2x bruto (às vezes precisa antes de limpar)
    [$e1, $pe1, $_] = melhor_por_passes($s0, 'latin1_as_utf8_once', 3);
    $e1 = limpar_mojibake_artifacts($e1);
    $cands[] = ['latin1(raw)->clean', $e1, $pe1];

    // v16
    [$e1, $pe1, $_] = melhor_por_passes($s0, 'algoritmo_v16', 1);
    $cands[] = ['v16', $e1, $pe1];

    // v17
    [$e1, $pe1, $_] = melhor_por_passes($s0, 'algoritmo_v17', 1);
    $cands[] = ['v17', $e1, $pe1];

    // Escolha final por score (e desempate por menos passes)
    $bestKind = $cands[0][0];
    $bestText = $cands[0][1];
    $bestPass = $cands[0][2];
    $bestScore = mojibake_score($bestText);

    foreach ($cands as [$kind, $txt, $pass]) {
        $sc = mojibake_score($txt);
        if ($sc < $bestScore || ($sc === $bestScore && $pass < $bestPass)) {
            $bestKind = $kind;
            $bestText = $txt;
            $bestPass = $pass;
            $bestScore = $sc;
        }
    }

    return [$bestText, $bestPass, $bestScore, $bestKind];
}

function iso_to_utf8(string $s): string {
    return mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
}

function utf8_to_iso(string $s): string {
    // Pode perder caractere fora do ISO -> vira '?'
    $iso = mb_convert_encoding($s, 'ISO-8859-1', 'UTF-8');
    // Reexibe em UTF-8 na UI
    return mb_convert_encoding($iso, 'UTF-8', 'ISO-8859-1');
}

/**
 * Pipeline pedido: Tokens + Adaptative (agora realmente “melhor tentativa”).
 */
function pipeline_tokens_adaptative(string $s): array {
    $s1 = reverter_tokens($s);
    $s1 = limpar_mojibake_artifacts($s1);

    [$best, $pass, $score, $kind] = melhor_tentativa($s1);
    
    $best = dicionario_pos_correcoes($best);
    
    return [$best, $pass, $score, $kind];
}

/**
 * Helper: desfazer/refazer
 */
function push_undo(string $current): void {
    $_SESSION['undo'][] = $current;
    $_SESSION['redo'] = [];
}

/**
 * Função pedida: recebe array de registros e monta uma tabela HTML,
 * aplicando pipeline (Tokens + Adaptative) em cada célula.
 */
function converter_tabela(array $rows): string {
    if (!$rows) return '<div class="res">Nenhuma linha para exibir.</div>';

    $first = $rows[0];
    $cols = array_keys($first);

    $html = "<div class='table-responsive'><table class='tbl'><thead><tr></div>";
    foreach ($cols as $c) {
        $html .= "<th>" . htmlspecialchars((string)$c, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</th>";
    }
    $html .= "<th>__fix_kind</th><th>__fix_pass</th><th>__fix_score</th>";
    $html .= "</tr></thead><tbody>";

    foreach ($rows as $r) {
        $lineKind = '';
        $linePass = 0;
        $lineScore = 0;

        $html .= "<tr>";
        foreach ($cols as $c) {
            $val = isset($r[$c]) ? (string)$r[$c] : '';
            [$fixed, $pass, $score, $kind] = pipeline_tokens_adaptative($val);

            $safe = htmlspecialchars($fixed, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $original = htmlspecialchars($val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            
            if ($original !== $safe) {
                $safe = "<span title='Original: {$original}' style='background:#ffff99;'>" . $safe . "</span>";
            }

            $html .= "<td>{$safe}</td>";

            // métricas por linha (máximo)
            if ($score >= $lineScore) {
                $lineScore = $score;
                $linePass  = $pass;
                $lineKind  = $kind;
            }
        }

        $html .= "<td>" . htmlspecialchars($lineKind ?: 'tokens+best', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</td>";
        $html .= "<td>{$linePass}</td>";
        $html .= "<td>{$lineScore}</td>";
        $html .= "</tr>";
    }

    $html .= "</tbody></table>";
    return $html;
}

function algoritmo_v16(string $s): string {

    //Retorna o par UTF-8 reconstruido (C3+Final), NAO o char convertido.
    // $pos_limpeza = preg_replace_callback('/\xC3[A-Za-z]*\xC2([\x80-\xBF])/s', function($m) {
    $pos_limpeza = preg_replace_callback('/\xC3[^ \r\n]*?\xC2([\x80-\xFF])/s', function($m) {
        $byte_final = $m[1];
        $par_utf8 = "\xC3" . $byte_final;
        
        // Valida: se isso é UTF-8, converte pra ISO e volta pra UTF-8 (vira caractere “normal”).
        if (mb_check_encoding($par_utf8, 'UTF-8')) {
            $iso = @mb_convert_encoding($par_utf8, 'ISO-8859-1', 'UTF-8');
            if ($iso !== false && $iso !== '' && $iso !== '?') {

                $iso = dicionario_pos_correcoes($iso);
                $iso = mb_convert_encoding($iso, 'UTF-8', 'ISO-8859-1');

                return $iso;
            }
        }

        return $m[0];
        
    }, $s) ?? $s;

    return $pos_limpeza;

}

function algoritmo_v17(string $s): string {

    //Retorna o par UTF-8 reconstruido (C3+Final), NAO o char convertido.
    $pos_limpeza = preg_replace_callback('/\xC3[A-Za-z]*\xC2([\x80-\xBF])/s', function($m) {
    // $pos_limpeza = preg_replace_callback('/\xC3[^ \r\n]*?\xC2([\x80-\xFF])/s', function($m) {
        $byte_final = $m[1];
        $par_utf8 = "\xC3" . $byte_final;
        
        // Valida: se isso é UTF-8, converte pra ISO e volta pra UTF-8 (vira caractere “normal”).
        if (mb_check_encoding($par_utf8, 'UTF-8')) {
            $iso = @mb_convert_encoding($par_utf8, 'ISO-8859-1', 'UTF-8');
            if ($iso !== false && $iso !== '' && $iso !== '?') {

                $iso = dicionario_pos_correcoes($iso);
                $iso = mb_convert_encoding($iso, 'UTF-8', 'ISO-8859-1');

                return $iso;
            }
        }

        return $m[0];
        
    }, $s) ?? $s;

    return $pos_limpeza;

}

function fix_artifact_ia(string $s): string {
    // "ìâ" vira ""
    $s = str_replace(["ìâ\t", "ìâ " , "ìâ"], ["\t", " ", ""], $s);
    $s = str_replace(["ìá\t", "ìá " , "ìá"], ["\t", " ", ""], $s);
    $s = str_replace(["ìÁ\t", "ìÁ " , "ìÁ"], ["\t", " ", ""], $s);
    $s = str_replace(["ìÃ\t", "ìÃ " , "ìÃ"], ["\t", " ", ""], $s);

    return $s;
}

function dicionario_pos_correcoes(string $s): string{
    
    $abreAspas = '(?:â\?\?|â€œ|â€|â€\x9c|�\?\?)';
    $fechaAspas = '(?:â\?\x9d|â\?|â€|â€�|â€\x9d|�\?|�\?\x9d)';

    // 1) Caso mais comum: abre + meio + fecha
    $s = preg_replace("/$abreAspas(.*?)$fechaAspas/us", "\"$1\"", $s) ?? $s;


    $abreAspas  = '(?:\x{FFFD}ì\x{FFFD}\x{FFFD})'; // "�ì��" abre aspas  (U+FFFD + ì + U+FFFD + U+FFFD)
    $fechaAspas = '(?:\x{FFFD}ì\x{FFFD})'; // "�ì�" fecha aspas (U+FFFD + ì + U+FFFD)

    $s = preg_replace("/$abreAspas(.*?)$fechaAspas/us", "\"$1\"", $s) ?? $s;


    // // 2) Caso em que o meio já tem lixo tipo �?? ... �?� (fica mais “quebrado”), tenta salvar pelo menos a estrutura de aspas.
    // $s = preg_replace('/(?:â\?\?|�\?\?)(.*?)(?:â\?|�\?)/us', "\"$1\"", $s) ?? $s;

    // "ìâ" vira ""
    $s = fix_artifact_ia($s);

    // ð -> É
    $s = str_replace("ð", "É", $s);

    // Remove repetições de acentuados (ex: ÃÃÃ -> '')
    // $s = preg_replace('/([À-ÿ])\1+/u', '', $s) ?? $s;
    $s = str_replace("ááá", "", $s);



    return $s;
}


// Ações UI
$info = '';

try {
    if ($acao === 'limpar') {
        $texto_atual = '';
        $_SESSION['undo'] = [];
        $_SESSION['redo'] = [];
        $info = 'Limpou texto e histórico.';
    } 
    elseif ($acao === 'desfazer') {
        if (!empty($_SESSION['undo'])) {
            $_SESSION['redo'][] = $texto_atual;
            $texto_atual = array_pop($_SESSION['undo']);
            $info = 'Desfazer aplicado.';
        }
    } 
    elseif ($acao === 'refazer') {
        if (!empty($_SESSION['redo'])) {
            $_SESSION['undo'][] = $texto_atual;
            $texto_atual = array_pop($_SESSION['redo']);
            $info = 'Refazer aplicado.';
        }
    } 
    elseif ($acao !== '') {
        push_undo($texto_atual);

        if ($acao === 'reverter_tokens') {
            $texto_atual = reverter_tokens($texto_atual);
            $info = 'Reverteu tokens.';
        } 
        
        elseif ($acao === 'limpar_invisiveis') {
            $texto_atual = limpar_invisiveis($texto_atual);
            $info = 'Removeu invisíveis/controles.';
        } 
        
        elseif ($acao === 'cp1252_utf8') {
            $texto_atual = cp1252_as_utf8_once($texto_atual);
            $info = 'Aplicou CP1252->UTF-8 (1 passo).';
        } 
        
        elseif ($acao === 'limpar_mojibake') {
            $texto_atual = limpar_mojibake_artifacts($texto_atual);
            $info = 'Limpou artefatos de mojibake.';
        } 

        elseif ($acao === 'algoritmo_v16') {
            $texto_atual = algoritmo_v16($texto_atual);
            $info = 'Aplicou o algoritmo_v16.';
        } 
        
        elseif ($acao === 'algoritmo_v17') {
            $texto_atual = algoritmo_v17($texto_atual);
            $info = 'Aplicou o algoritmo_v17.';
        } 
        
        elseif ($acao === 'pipeline_tokens_adaptative') {
            [$texto_atual, $pass, $score, $kind] = pipeline_tokens_adaptative($texto_atual);
            $info = "Pipeline Tokens+Best aplicado (kind={$kind}, pass={$pass}, score={$score}).";
        } 
        
        elseif ($acao === 'iso_utf8') {
            $texto_atual = iso_to_utf8($texto_atual);
            $info = 'Converteu ISO-8859-1 -> UTF-8 (interpretando texto atual como ISO).';
        } 
        
        elseif ($acao === 'utf8_iso') {
            $texto_atual = utf8_to_iso($texto_atual);
            $info = 'Converteu UTF-8 -> ISO-8859-1 (com possível perda) e reexibiu em UTF-8.';
        }

        elseif ($acao === 'dicionario') {
            $texto_atual = dicionario_pos_correcoes($texto_atual);
            $info = 'Aplicou o dicionário de correções.';
        }
    }
} catch (Throwable $e) {
    $info = 'ERRO: ' . $e->getMessage();
}

$count_undo = count($_SESSION['undo']);
$count_redo = count($_SESSION['redo']);

// HEX preview (primeiros 200 bytes)
$hex = $texto_atual !== '' ? chunk_split(bin2hex(substr($texto_atual, 0, 200)), 2, ' ') : '';
?>
<!doctype html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">
  <title>Mojibake Lab</title>
  <style>
    body{font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace; background:#eee; padding:20px;}
    .container{max-width:1100px; margin:0 auto; background:#fff; padding:18px; border-radius:8px; box-shadow:0 2px 8px rgba(0,0,0,.12);}
    textarea{width:100%; height:220px; padding:10px; border:1px solid #ccc; font-size:14px; border-radius:6px;}
    .bar{display:flex; gap:8px; flex-wrap:wrap; margin:10px 0;}
    button{padding:9px 12px; cursor:pointer; border:1px solid #999; background:#f2f2f2; border-radius:6px;}
    button:hover{background:#e9e9e9;}
    .act{background:#d7ecff; border-color:#2b7bbb;}
    .util{background:#efefef; border-color:#777;}
    .undo{background:#fff4d1; border-color:#caa400;}
    .danger{background:#ffe1e1; border-color:#cc2d2d;}
    .info{padding:8px 10px; background:#f7f7f7; border:1px solid #ddd; border-radius:6px; margin:10px 0;}
    .res{font-size:12px; color:#333; margin-top:10px; word-break:break-all;}
    .tbl{width:100%; border-collapse:collapse; margin-top:14px; font-size:12px;}
    .tbl th,.tbl td{border:1px solid #ddd; padding:6px; vertical-align:top;}
    .tbl th{background:#fafafa;}
    .table-responsive {width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; /* iOS */ }
    .table-responsive table {border-collapse: collapse; width: 100%; min-width: 800px; /* ajuste conforme sua tabela */}

  </style>
</head>
<body>
<div class="container">
  <h3>Mojibake Lab</h3>

  <?php if ($info): ?>
    <div class="info"><?php echo htmlspecialchars($info, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
  <?php endif; ?>

  <form method="post">
    <textarea name="texto"><?php echo htmlspecialchars($texto_atual, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></textarea>

    <div class="bar">
      <button type="submit" name="acao" value="reverter_tokens" class="act">Reverter tokens</button>
      <button type="submit" name="acao" value="limpar_invisiveis" class="act">Limpar invisíveis</button>
      <button type="submit" name="acao" value="cp1252_utf8" class="act">CP1252→UTF-8</button>
      <button type="submit" name="acao" value="limpar_mojibake" class="act">Limpar mojibake</button>
      <button type="submit" name="acao" value="algoritmo_v16" class="act">Algoritmo_V16</button>
      <button type="submit" name="acao" value="algoritmo_v17" class="act">Algoritmo_V17</button>
      <button type="submit" name="acao" value="dicionario" class="act">Dicionário de correções</button>
      <button type="submit" name="acao" value="pipeline_tokens_adaptative" class="act">Pipeline: Tokens + Adaptative</button>
    </div>

    <div class="bar">
      <button type="submit" name="acao" value="iso_utf8" class="util">ISO→UTF-8</button>
      <button type="submit" name="acao" value="utf8_iso" class="util">UTF-8→ISO</button>
    </div>

    <div class="bar">
      <button type="submit" name="acao" value="desfazer" class="undo" <?php if(!$count_undo) echo 'disabled'; ?>>Desfazer</button>
      <button type="submit" name="acao" value="refazer" class="undo" <?php if(!$count_redo) echo 'disabled'; ?>>Refazer</button>
      <button type="submit" name="acao" value="limpar" class="danger" style="margin-left:auto;">Limpar</button>
    </div>
  </form>

  <?php if($texto_atual !== ''): ?>
    <div class="res"><strong>HEX (primeiros 200 bytes):</strong> <?php echo htmlspecialchars($hex, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>...</div>
  <?php endif; ?>

  <?php
  // Exemplo de uso da converter_tabela() (deixe comentado; você disse que vai plugar a query):
  /*
  $rows = [
      ['id'=>1, 'campo'=>'JA144Aƒa193a€°SSICA MENDONA144Aƒa193a€¡A', 'obs'=>'nA144A£o gosta... maA144A§A144A£'],
      ['id'=>2, 'campo'=>'JÃƒâ€°SSICA MENDONÃƒâ€¡A', 'obs'=>'...'],
  ];
  echo converter_tabela($rows);
  */

    $bd = new SqlPDO();

    $campos_alvo = [
        'id', 'diagnostico', 'historico_desenvolvimento', 'controle_esfincteres', 'autonomia_higiene',
        'sono', 'alimentacao', 'medicacao', 'manias', 'sexualidade', 'habilidades_sociais',
        'expectativas_familia', 'antecedentes_escolares', 'antecedentes_clinicos',
        'informacoes_relevantes', 'objetivos', 'estrategias', 'relatorio_primeiro_semestre',
        'relatorio_segundo_semestre', 'observacao'
    ];
    $campos_alvo = implode(', ', $campos_alvo);

    $sql = "SELECT $campos_alvo FROM pei_aee WHERE id BETWEEN 364 AND 412";

    $consulta = [];
    // $consulta = $bd->select($sql);
    
    $consulta = mb_convert_encoding($consulta, 'UTF-8', 'ISO-8859-1');
    $tabela = converter_tabela($consulta);
    
    // $tabela = mb_convert_encoding($tabela, 'UTF-8', 'ISO-8859-1');

    echo $tabela;

  ?>
</div>
</body>
</html>
