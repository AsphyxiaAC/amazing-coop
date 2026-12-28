<?php
// Exporta el rank de AMAZING COOP a datos.js (lo lee index.html).
// Solo sube a la web nombres, estadisticas y foto del Top 3. Nunca IP ni SteamID.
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
        FROM {$PREFIJO}players WHERE ($total) > 0 ORDER BY pts DESC")->fetchAll();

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

    $jugadores = [];
    foreach ($filas as $i => $f) {
        $j = ['n' => (string)$f['name']];
        foreach (['pts', 'kills', 'headshots', 'tanks', 'witches', 'curas', 'revividas'] as $k) $j[$k] = (int)$f[$k];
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

    $datos = json_encode(['jugadores' => $jugadores, 'campanas' => (object)$campanas, 'fecha' => date('d/m/Y H:i'), 'videos' => $videos],
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    file_put_contents(__DIR__ . '/datos.js', "const DATA=$datos;\n");
    echo 'Listo: datos.js con ' . count($jugadores) . " jugadores.\n";
} catch (Exception $e) {
    echo 'Error: ' . $e->getMessage() . "\n";
    exit(1);
}
