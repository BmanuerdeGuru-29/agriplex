<?php
/**
 * Start or stop assisted mode. In assisted mode the agent's session acts as
 * the farmer (so every normal page works), with a banner, an audit record in
 * agent_sessions, and restrictions on payout details and passwords.
 */
require __DIR__ . '/../../includes/bootstrap.php';

if (!is_post()) {
    redirect('/');
}
csrf_check();

if (input('action') === 'stop') {
    $agentId = (int) ($_SESSION['acting_agent_id'] ?? 0);
    if ($agentId) {
        db()->prepare('UPDATE agent_sessions SET ended_at = NOW() WHERE id = ? AND ended_at IS NULL')->execute([$_SESSION['agent_session_id'] ?? 0]);
        session_regenerate_id(true);
        $_SESSION['user_id'] = $agentId;
        unset($_SESSION['acting_agent_id'], $_SESSION['agent_session_id']);
        flash('info', 'You are back in your own account.');
    }
    redirect('/agent/farmers.php');
}

// Start helping a farmer: only the farmer's own agent, from the agent's own session.
$agent = require_login('agent');
if (acting_agent()) {
    redirect('/dashboard.php');
}
$s = db()->prepare("SELECT * FROM users WHERE id = ? AND role = 'farmer' AND agent_id = ? AND status = 'active'");
$s->execute([(int) input('farmer_id'), $agent['id']]);
$farmer = $s->fetch();
if (!$farmer) {
    abort(403, 'You can only help farmers you registered.');
}

db()->prepare('INSERT INTO agent_sessions (agent_id, farmer_id) VALUES (?, ?)')->execute([$agent['id'], $farmer['id']]);
session_regenerate_id(true);
$_SESSION['agent_session_id'] = (int) db()->lastInsertId();
$_SESSION['acting_agent_id'] = (int) $agent['id'];
$_SESSION['user_id'] = (int) $farmer['id'];
flash('info', 'You are now helping ' . $farmer['name'] . '. Everything you do is recorded as done by you on their behalf.');
redirect('/dashboard.php');
