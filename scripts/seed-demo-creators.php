<?php
/** Run from the command line to add fictional creators and reporting history. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../inc/bootstrap.php';

$month = valid_month($argv[1] ?? date('Y-m'));
if (!$month) {
    fwrite(STDERR, "Usage: php scripts/seed-demo-creators.php [YYYY-MM]\n");
    exit(1);
}

$creators = [
    ['Amara Brooks', 'Personal Finance'],
    ['Benji Cole', 'Home Cooking'],
    ['Clara Nguyen', 'Productivity'],
    ['Devon Reed', 'Fitness'],
    ['Elena Park', 'Tech Reviews'],
    ['Felix Rivera', 'Travel'],
    ['Grace Okafor', 'Career Coaching'],
    ['Hugo Bennett', 'Photography'],
    ['Iris Shah', 'Design'],
    ['Jules Morgan', 'Gaming'],
    ['Kai Ellis', 'Education'],
    ['Lena Ortiz', 'Wellness'],
];

$pdo = db();
$pdo->beginTransaction();
$created = 0;
try {
    $milestones = milestone_keys();
    foreach ($creators as $index => [$name, $niche]) {
        $handle = strtolower(str_replace(' ', '', $name));
        $email = $handle . '@tylertracker-demo.example';
        if (q('SELECT id FROM users WHERE email=?', [$email])->fetchColumn()) continue;

        // A random password is discarded so seeded profiles cannot be signed into with demo credentials.
        q('INSERT INTO users (name,email,password_hash,role,is_active,handle,niche,start_month,created_at) VALUES (?,?,?,?,1,?,?,?,?)',
            [$name . ' (Demo)', $email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), 'creator',
             '@' . $handle, $niche, month_shift($month, -5), now()]);
        $cid = (int)$pdo->lastInsertId();
        get_goals($cid);
        $latestOffset = $index % 4 === 1 ? -1 : 0;
        for ($offset = -5; $offset <= $latestOffset; $offset++) {
            $period = month_shift($month, $offset);
            $growth = $offset + 5;
            $subscribers = 1200 + ($index * 2140) + ($growth * (160 + $index * 27));
            $sponsor = 290 + ($index * 335) + ($growth * (55 + $index * 9));
            $products = ($index % 3 === 0 ? 0 : 135 + $index * 160) + $growth * 42;
            q('INSERT INTO monthly_entries (creator_id,month,sponsor_rev,info_rev,subscribers,income_streams,last_meeting,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?,?)',
                [$cid, $period, $sponsor, $products, $subscribers, 1 + ($index % 4), $period . '-08', $cid, $period . '-08 12:00:00']);
        }
        $latest = month_shift($month, $latestOffset);
        $completed = intdiv($index * count($milestones), count($creators) - 1);
        foreach ($milestones as $position => $key) {
            $status = $position < $completed ? 'cp' : ($position === $completed && $index > 0 ? 'ip' : 'todo');
            q('INSERT INTO milestone_status (creator_id,month,milestone_key,status) VALUES (?,?,?,?)', [$cid, $latest, $key, $status]);
        }
        q('INSERT INTO phase_notes (creator_id,month,phase_key,notes) VALUES (?,?,?,?)',
            [$cid, $latest, phases()[0]['key'], 'Demo note: Review the strongest recent post and plan a follow-up for next month.']);
        q('INSERT INTO activity (creator_id,actor_id,month,action,detail,created_at) VALUES (?,?,?,?,?,?)',
            [$cid, $cid, $latest, 'entry', '', $latest . '-08 12:00:00']);
        $created++;
    }
    $pdo->commit();
} catch (Throwable $error) {
    $pdo->rollBack();
    fwrite(STDERR, 'Demo creation failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

echo "Added $created demo creators. Existing profiles were skipped.\n";
