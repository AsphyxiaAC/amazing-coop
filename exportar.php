<?php
// Exporta el rank de AMAZING COOP a datos.js (lo lee index.html).
// Solo sube a la web nombres, estadisticas y foto del Top 3. Nunca IP ni SteamID.
// historial.json (semana, mes y flechas) se queda en la PC: no borrarlo ni subirlo.
$HOST = 'localhost'; $BASE = 'amazing_coop'; $USER = 'root'; $PASS = ''; $PREFIJO = '';
date_default_timezone_set('America/Lima');

try {
    $db = new PDO(getenv('RANK_DSN') ?: "mysql:host=$HOST;dbname=$BASE;charset=utf8mb4", $USER, $PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

    $modos = ['', '_survivors', '_infected', '_realism', '_survival', '_scavenge_survivors',
              '_scavenge_infected', '_realism_survivors', '_realism_infected', '_mutations'];
    $total = implode('+', array_map(fn($m) => "points$m", $modos));

    $filas = $db->query("SELECT steamid, name, ($total) AS pts, kills, headshots, award_tankkill AS tanks,
        award_witchcrowned AS witches, award_medkit AS curas, award_revive AS revividas
        FROM {$PREFIJO}players WHERE ($total) > 0 ORDER BY pts DESC, kills DESC, steamid")->fetchAll();

    // Foto de Steam del Top 3 (perfil publico, sin clave). Se incrusta la imagen, no el ID.
    function foto(string $steam2): ?string {
        if (!preg_match('/^STEAM_\d:([01]):(\d+)$/', $steam2, $m)) return null;
        $id64 = 76561197960265728 + (int)$m[2] * 2 + (int)$m[1];
        $ctx = stream_context_create(['http' => ['timeout' => 8]]);
        $xml = @file_get_contents("https://steamcommunity.com/profiles/$id64/?xml=1", false, $ctx);
        if (!$xml || !preg_match('~<avatarFull><!\[CDATA\[(https://[^\]]+)\]\]>~', $xml, $u)) return null;
        $img = @file_get_contents($u[1], false, $ctx);
        return $img ? 'data:image/jpeg;base64,' . base64_encode($img) : null;
    }

    // Historial: una foto de los puntos por dia. 'inicio' es la primera de todas.
    $campos = ['pts', 'kills', 'headshots', 'tanks', 'witches'];
    $hoy = date('Y-m-d');
    $archivo = __DIR__ . '/historial.json';
    $h = ['sal' => bin2hex(random_bytes(16)), 'desde' => $hoy, 'inicio' => null, 'dias' => [], 'record' => null];
    if (is_file($archivo)) {
        $h = json_decode((string)file_get_contents($archivo), true);
        if (!is_array($h) || !isset($h['sal'], $h['desde'], $h['dias'])) throw new Exception('historial.json esta danado');
    }
    $actual = [];
    foreach ($filas as $f) $actual[$f['steamid']] = array_map(fn($k) => (int)$f[$k], $campos);
    $h['inicio'] ??= $actual;
    ksort($h['dias']);

    // Ultima foto anterior a una fecha (null si no hay)
    $previa = function (string $fecha) use ($h): ?array {
        $r = null;
        foreach ($h['dias'] as $d => $foto) if ($d < $fecha) $r = $foto;
        return $r;
    };
    $ganado = function (array $base, string $id) use ($actual): array {
        $a = $actual[$id]; $b = $base[$id] ?? [0, 0, 0, 0, 0];
        if ($a[0] < $b[0]) $b = [0, 0, 0, 0, 0]; // se borro el rank
        return array_map(fn($x, $y) => max(0, $x - $y), $a, $b);
    };
    $lunes = date('Y-m-d', strtotime('monday this week'));
    $dia1 = date('Y-m-01');
    $base = ['semana' => $previa($lunes) ?? $h['inicio'], 'mes' => $previa($dia1) ?? $h['inicio']];
    $periodos = [];
    foreach (['semana' => $lunes, 'mes' => $dia1] as $k => $d) $periodos[$k] = date('d/m/Y', strtotime(max($d, $h['desde'])));

    // Puesto en la ultima foto de un dia anterior (para las flechas)
    $ayer = $previa($hoy);
    $antes = [];
    if ($ayer) {
        $ids = array_keys($ayer);
        usort($ids, fn($a, $b) => [$ayer[$b][0], $ayer[$b][1], $a] <=> [$ayer[$a][0], $ayer[$a][1], $b]);
        $antes = array_flip($ids);
    }
    // Mejor dia: solo si hay foto de ayer mismo, o si hoy es el primer dia
    $baseDia = $h['dias'][date('Y-m-d', strtotime('yesterday'))] ?? ($h['desde'] === $hoy ? $h['inicio'] : null);

    $jugadores = [];
    foreach ($filas as $i => $f) {
        $id = (string)$f['steamid'];
        $j = ['id' => substr(hash_hmac('sha256', $id, $h['sal']), 0, 10), 'n' => (string)$f['name']];
        foreach (['pts', 'kills', 'headshots', 'tanks', 'witches', 'curas', 'revividas'] as $k) $j[$k] = (int)$f[$k];
        foreach ($base as $k => $b) { $g = $ganado($b, $id); if ($g[0] > 0) $j[$k] = $g; }
        if ($ayer) $j['antes'] = isset($antes[$id]) ? $antes[$id] + 1 : 0;
        if ($baseDia !== null && ($g = $ganado($baseDia, $id)[0]) > ($h['record']['pts'] ?? 0))
            $h['record'] = ['n' => $j['n'], 'pts' => $g, 'fecha' => date('d/m/Y')];
        if ($i < 3) $j['foto'] = foto((string)$f['steamid']);
        $jugadores[] = $j;
    }

    // Campanas: minutos jugados y puntos, agrupando c1m1, c1m2... en c1
    $campanas = [];
    foreach ($db->query("SELECT name, SUM(playtime_nor+playtime_adv+playtime_exp) AS minutos,
            SUM(points_nor+points_adv+points_exp) AS pts FROM {$PREFIJO}maps GROUP BY name")->fetchAll() as $m) {
        if (!preg_match('/^c(\d{1,2})m\d/i', $m['name'], $c) || $c[1] < 1 || $c[1] > 14) continue;
        $n = (int)$c[1];
        $campanas[$n]['minutos'] = ($campanas[$n]['minutos'] ?? 0) + (int)$m['minutos'];
        $campanas[$n]['pts'] = ($campanas[$n]['pts'] ?? 0) + (int)$m['pts'];
    }

    // Los 10 videos mas recientes del canal (feed publico de YouTube)
    $videos = [];
    $feed = getenv('RANK_FEED') ?: 'https://www.youtube.com/feeds/videos.xml?channel_id=UCe5bBa8B0vmGacedc3P_UEA';
    $xml = @file_get_contents($feed, false, stream_context_create(['http' => ['timeout' => 10]]));
    $rss = $xml ? @simplexml_load_string($xml) : false;
    if ($rss) {
        foreach ($rss->entry as $e) {
            $id = (string)$e->children('yt', true)->videoId;
            if (preg_match('/^[\w-]{11}$/', $id)) $videos[] = ['id' => $id, 'titulo' => (string)$e->title];
            if (count($videos) === 10) break;
        }
    }
    if (!$videos) echo "Aviso: no se pudieron leer los videos de YouTube.\n";

    $datos = json_encode(['jugadores' => $jugadores, 'campanas' => (object)$campanas, 'fecha' => date('d/m/Y H:i'), 'videos' => $videos,
        'periodos' => $periodos, 'record_dia' => $h['record']],
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    file_put_contents(__DIR__ . '/datos.js', "const DATA=$datos;\n");
    $h['dias'][$hoy] = $actual;
    $h['dias'] = array_slice($h['dias'], -62, null, true);
    file_put_contents("$archivo.tmp", json_encode($h, JSON_THROW_ON_ERROR));
    rename("$archivo.tmp", $archivo);
    echo 'Listo: datos.js con ' . count($jugadores) . " jugadores.\n";
} catch (Exception $e) {
    echo 'Error: ' . $e->getMessage() . "\n";
    exit(1);
}
