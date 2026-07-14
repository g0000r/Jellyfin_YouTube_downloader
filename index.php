<?php
// Configuration - Define available user lists
$lists = [
    'bill' => '/opt/youtube/bill_list.txt',
    'bob'  => '/opt/youtube/bob_list.txt'
];

// Determine active list
$active_user = isset($_GET['user']) && array_key_exists($_GET['user'], $lists) ? $_GET['user'] : 'bill';
$file_path = $lists[$active_user];
$message = '';

// Handle Form Submission (Saving changes)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save'])) {
    if (is_writable($file_path)) {
        $file_content = "";
        if (isset($_POST['urls']) && is_array($_POST['urls'])) {
            foreach ($_POST['urls'] as $index => $url) {
                $url = trim($url);
                if (empty($url)) continue;
                
                $limit = intval($_POST['limits'][$index] ?? 5);
                $days = intval($_POST['days'][$index] ?? 14);
                $exclude = trim($_POST['excludes'][$index] ?? '');
                // If the checkbox isn't checked, block_shorts = 1, otherwise 0
                $block_shorts = isset($_POST['block_shorts'][$index]) ? 1 : 0;
                
                // Sanitize user inputs to make sure they don't break the delimiter
                $exclude = str_replace('|', '', $exclude);
                
                // Construct format: URL|limit|days|exclude_keywords|block_shorts
                $file_content .= "{$url}|{$limit}|{$days}|{$exclude}|{$block_shorts}\n";
            }
        }
        
        if (file_put_contents($file_path, $file_content) !== false) {
            $message = "<div class='alert success'>List updated successfully for " . ucfirst($active_user) . "!</div>";
        } else {
            $message = "<div class='alert error'>Error writing to file.</div>";
        }
    } else {
        $message = "<div class='alert error'>Permissions error: Web server cannot write to this file.</div>";
    }
}

// Read current file data
$channels = [];
if (file_exists($file_path)) {
    $lines = file($file_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos($line, '#') === 0) continue; // Skip comments
        $parts = explode('|', $line);
        if (count($parts) >= 1) {
            $channels[] = [
                'url'          => trim($parts[0]),
                'limit'        => isset($parts[1]) ? intval($parts[1]) : 5,
                'days'         => isset($parts[2]) ? intval($parts[2]) : 14,
                'exclude'      => isset($parts[3]) ? trim($parts[3]) : '',
                // Default to blocking shorts (1) for bill, but allow toggling
                'block_shorts' => isset($parts[4]) ? intval($parts[4]) : ($active_user === 'bill' ? 1 : 0)
            ];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Household DVR Subscription Manager</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #121212; color: #e0e0e0; margin: 40px; }
        .container { max-width: 1100px; margin: 0 auto; background: #1e1e1e; padding: 25px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.5); }
        h2 { color: #fff; margin-top: 0; }
        .tabs { margin-bottom: 20px; border-bottom: 1px solid #333; padding-bottom: 10px; }
        .tab { display: inline-block; padding: 10px 20px; background: #2a2a2a; color: #aaa; text-decoration: none; border-radius: 4px; margin-right: 10px; font-weight: bold; }
        .tab.active { background: #007acc; color: #fff; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        th { text-align: left; padding: 10px; background: #2d2d2d; color: #fff; border-bottom: 2px solid #444; font-size: 14px; }
        td { padding: 10px; border-bottom: 1px solid #333; }
        input[type="text"] { width: 92%; padding: 8px; background: #2d2d2d; border: 1px solid #444; color: #fff; border-radius: 4px; }
        input[type="number"] { width: 60px; padding: 8px; background: #2d2d2d; border: 1px solid #444; color: #fff; border-radius: 4px; text-align: center; }
        .btn { padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        .btn-save { background: #4caf50; color: white; }
        .btn-add { background: #007acc; color: white; margin-bottom: 20px; }
        .btn-remove { background: #f44336; color: white; padding: 6px 12px; }
        .alert { padding: 15px; margin-bottom: 20px; border-radius: 4px; font-weight: bold; }
        .success { background: #2e7d32; color: #fff; }
        .error { background: #c62828; color: #fff; }
        .center { text-align: center; }
    </style>
    <script>
        function addRow() {
            const table = document.getElementById("channels-table").getElementsByTagName('tbody')[0];
            const rowCount = table.rows.length;
            const row = table.insertRow(rowCount);
            const isbob = "<?= $active_user ?>" === "bob";
            const shortsChecked = isbob ? "" : "checked";
            
            row.innerHTML = `
                <td><input type="text" name="urls[]" placeholder="https://www.youtube.com/@Channel/videos" required></td>
                <td><input type="number" name="limits[]" value="5" min="1"></td>
                <td><input type="number" name="days[]" value="14" min="1"></td>
                <td><input type="text" name="excludes[]" placeholder="e.g. weekly submissions"></td>
                <td class="center">
                    <input type="hidden" name="block_shorts[${rowCount}]" value="0">
                    <input type="checkbox" name="block_shorts[${rowCount}]" value="1" ${shortsChecked}>
                </td>
                <td><button type="button" class="btn btn-remove" onclick="removeRow(this)">Remove</button></td>
            `;
            reindexCheckboxes();
        }
        function removeRow(button) {
            const row = button.parentNode.parentNode;
            row.parentNode.removeChild(row);
            reindexCheckboxes();
        }
        function reindexCheckboxes() {
            const rows = document.getElementById("channels-table").getElementsByTagName('tbody')[0].rows;
            for (let i = 0; i < rows.length; i++) {
                const inputs = rows[i].getElementsByTagName('input');
                for (let j = 0; j < inputs.length; j++) {
                    if (inputs[j].name.startsWith('block_shorts')) {
                        inputs[j].name = `block_shorts[${i}]`;
                    }
                }
            }
        }
    </script>
</head>
<body>

<div class="container">
    <h2>Household DVR Subscription Manager</h2>
    
    <div class="tabs">
        <?php foreach ($lists as $user => $path): ?>
            <a href="?user=<?= $user ?>" class="tab <?php echo $active_user === $user ? 'active' : ''; ?>">
                <?= ucfirst($user) ?>'s Channels
            </a>
        <?php endforeach; ?>
    </div>

    <?= $message ?>

    <form method="POST">
        <table id="channels-table">
            <thead>
                <tr>
                    <th>YouTube Playlist / Channel URL</th>
                    <th>Scan Limit</th>
                    <th>Keep (Days)</th>
                    <th>Title Exclusions (Negative Modifier)</th>
                    <th class="center">Block Shorts?</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($channels)): ?>
                    <tr>
                        <td><input type="text" name="urls[]" placeholder="https://www.youtube.com/@Channel/videos"></td>
                        <td><input type="number" name="limits[]" value="5" min="1"></td>
                        <td><input type="number" name="days[]" value="14" min="1"></td>
                        <td><input type="text" name="excludes[]" placeholder="e.g. weekly submissions"></td>
                        <td class="center">
                            <input type="hidden" name="block_shorts[0]" value="0">
                            <input type="checkbox" name="block_shorts[0]" value="1" <?= $active_user === 'bill' ? 'checked' : '' ?>>
                        </td>
                        <td><button type="button" class="btn btn-remove" onclick="removeRow(this)">Remove</button></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($channels as $index => $channel): ?>
                        <tr>
                            <td><input type="text" name="urls[]" value="<?= htmlspecialchars($channel['url']) ?>" required></td>
                            <td><input type="number" name="limits[]" value="<?= $channel['limit'] ?>" min="1"></td>
                            <td><input type="number" name="days[]" value="<?= $channel['days'] ?>" min="1"></td>
                            <td><input type="text" name="excludes[]" value="<?= htmlspecialchars($channel['exclude']) ?>" placeholder="e.g. weekly submissions"></td>
                            <td class="center">
                                <input type="hidden" name="block_shorts[<?= $index ?>]" value="0">
                                <input type="checkbox" name="block_shorts[<?= $index ?>]" value="1" <?= $channel['block_shorts'] ? 'checked' : '' ?>>
                            </td>
                            <td><button type="button" class="btn btn-remove" onclick="removeRow(this)">Remove</button></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <button type="button" class="btn btn-add" onclick="addRow()">+ Add Channel</button>
        <hr style="border: 0; border-top: 1px solid #333; margin-bottom: 20px;">
        <button type="submit" name="save" class="btn btn-save" onclick="reindexCheckboxes()">Save Changes</button>
    </form>
</div>

</body>
</html>
