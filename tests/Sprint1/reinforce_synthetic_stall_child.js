const { spawn } = require('child_process');

/**
 * Disposable synthetic child for ReinforceRunnerTimeoutTest.php.
 * Spawns one disposable synthetic descendant process, announces both PIDs on stdout/stderr
 * immediately, and intentionally never exits so the outer PHP runner's independent deadline
 * and process-tree cleanup are exercised directly.
 */
const descendant = spawn(
    process.execPath,
    ['-e', 'setInterval(function () {}, 60000);'],
    { stdio: 'ignore', windowsHide: true }
);

const payload = {
    child_pid: process.pid,
    descendant_pid: descendant.pid || 0,
    started_at: new Date().toISOString()
};

process.stdout.write(`[SYNTHETIC_CHILD_READY] ${JSON.stringify(payload)}\n`);
process.stderr.write(`[SYNTHETIC_CHILD_STDERR] ${JSON.stringify({ child_pid: process.pid, msg: 'active stderr stream before stall', ts: payload.started_at })}\n`);

// Intentionally never exit on our own.
setInterval(() => {}, 60000);
