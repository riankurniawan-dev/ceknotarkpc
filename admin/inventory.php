<?php
/**
 * Admin Inventory & Stock Management
 */

declare(strict_types=1);

$adminPageTitle = 'Inventori Stok';
$adminActiveMenu = 'inventory';

require_once __DIR__ . '/../includes/auth.php';
$currentAdmin = require_admin();
$pdo = db();

$categories = ['Aksesori', 'Komponen'];
$editId = validate_id($_GET['edit'] ?? null);
$editItem = null;
$q = trim((string)($_GET['q'] ?? ''));
$categoryFilter = in_array($_GET['category'] ?? '', $categories, true)
    ? (string)$_GET['category']
    : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_item') {
        $itemId = validate_id($_POST['id'] ?? null);
        $category = (string)($_POST['category'] ?? '');
        $name = trim((string)($_POST['name'] ?? ''));
        $deviceSeries = trim((string)($_POST['device_series'] ?? ''));
        $variant = trim((string)($_POST['variant'] ?? ''));
        $unit = trim((string)($_POST['unit'] ?? ''));
        $priceInput = (string)($_POST['price'] ?? '');
        $price = filter_var($priceInput, FILTER_VALIDATE_INT);
        $minimumStockInput = (string)($_POST['minimum_stock'] ?? '');
        $minimumStock = filter_var($minimumStockInput, FILTER_VALIDATE_INT);

        if (
            !in_array($category, $categories, true)
            || $name === ''
            || strlen($name) > 120
            || strlen($deviceSeries) > 160
            || strlen($variant) > 160
            || $unit === ''
            || strlen($unit) > 30
            || $price === false
            || $price < 0
            || $price > 1000000000
            || $minimumStock === false
            || $minimumStock < 0
            || $minimumStock > 1000000
        ) {
            flash_set('error', 'Periksa kembali jenis, nama, seri HP, satuan, harga, dan batas minimum stok.');
            redirect('admin/inventory.php' . ($itemId !== null ? '?edit=' . $itemId : ''));
        }

        try {
            if ($itemId !== null) {
                $stmt = $pdo->prepare(
                    'UPDATE inventory_items
                     SET category = :category, name = :name, device_series = :device_series,
                         variant = :variant, unit = :unit, price = :price, minimum_stock = :minimum_stock
                     WHERE id = :id'
                );
                $stmt->execute([
                    'category' => $category,
                    'name' => $name,
                    'device_series' => $deviceSeries !== '' ? $deviceSeries : null,
                    'variant' => $variant !== '' ? $variant : null,
                    'unit' => $unit,
                    'price' => $price,
                    'minimum_stock' => $minimumStock,
                    'id' => $itemId,
                ]);
                flash_set('success', 'Data barang inventori berhasil diperbarui.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO inventory_items (category, name, device_series, variant, unit, price, minimum_stock)
                     VALUES (:category, :name, :device_series, :variant, :unit, :price, :minimum_stock)'
                );
                $stmt->execute([
                    'category' => $category,
                    'name' => $name,
                    'device_series' => $deviceSeries !== '' ? $deviceSeries : null,
                    'variant' => $variant !== '' ? $variant : null,
                    'unit' => $unit,
                    'price' => $price,
                    'minimum_stock' => $minimumStock,
                ]);
                flash_set('success', 'Barang inventori berhasil ditambahkan. Catat stok awal melalui transaksi Stok Masuk.');
            }
        } catch (Throwable $e) {
            error_log('[RK PhoneCare Inventory Save Error] ' . $e->getMessage());
            flash_set('error', 'Gagal menyimpan data barang inventori.');
        }
        redirect('admin/inventory.php');
    } elseif ($action === 'move_stock') {
        $itemId = validate_id($_POST['item_id'] ?? null);
        $movementType = (string)($_POST['movement_type'] ?? '');
        $quantityInput = (string)($_POST['quantity'] ?? '');
        $quantity = filter_var($quantityInput, FILTER_VALIDATE_INT);
        $note = trim((string)($_POST['note'] ?? ''));

        if (
            $itemId === null
            || !in_array($movementType, ['Masuk', 'Keluar'], true)
            || $quantity === false
            || $quantity < 1
            || $quantity > 1000000
            || strlen($note) > 255
        ) {
            flash_set('error', 'Periksa kembali barang, jenis transaksi, jumlah, dan catatan stok.');
            redirect('admin/inventory.php');
        }

        try {
            $pdo->beginTransaction();
            $itemStmt = $pdo->prepare('SELECT stock_quantity FROM inventory_items WHERE id = :id FOR UPDATE');
            $itemStmt->execute(['id' => $itemId]);
            $item = $itemStmt->fetch();

            if (!$item) {
                $pdo->rollBack();
                flash_set('error', 'Barang inventori tidak ditemukan.');
                redirect('admin/inventory.php');
            }

            $stockBefore = (int)$item['stock_quantity'];
            if ($movementType === 'Keluar' && $quantity > $stockBefore) {
                $pdo->rollBack();
                flash_set('error', 'Stok tidak mencukupi untuk transaksi keluar.');
                redirect('admin/inventory.php');
            }

            $stockAfter = $movementType === 'Masuk'
                ? $stockBefore + $quantity
                : $stockBefore - $quantity;

            if ($movementType === 'Masuk') {
                $updateStmt = $pdo->prepare('UPDATE inventory_items SET stock_quantity = stock_quantity + :quantity WHERE id = :id');
            } else {
                $updateStmt = $pdo->prepare('UPDATE inventory_items SET stock_quantity = stock_quantity - :quantity WHERE id = :id');
            }
            $updateStmt->execute(['quantity' => $quantity, 'id' => $itemId]);

            $movementStmt = $pdo->prepare(
                'INSERT INTO inventory_movements
                    (inventory_item_id, user_id, movement_type, quantity, stock_before, stock_after, note)
                 VALUES (:item_id, :user_id, :movement_type, :quantity, :stock_before, :stock_after, :note)'
            );
            $movementStmt->execute([
                'item_id' => $itemId,
                'user_id' => $currentAdmin['id'],
                'movement_type' => $movementType,
                'quantity' => $quantity,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'note' => $note !== '' ? $note : null,
            ]);
            $pdo->commit();
            flash_set('success', 'Transaksi stok berhasil dicatat.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[RK PhoneCare Inventory Movement Error] ' . $e->getMessage());
            flash_set('error', 'Gagal mencatat transaksi stok.');
        }
        redirect('admin/inventory.php');
    }
}

$editItem = null;
if ($editId !== null) {
    try {
        $editStmt = $pdo->prepare('SELECT * FROM inventory_items WHERE id = :id LIMIT 1');
        $editStmt->execute(['id' => $editId]);
        $editItem = $editStmt->fetch() ?: null;
    } catch (Throwable $e) {
        error_log('[RK PhoneCare Inventory Edit Load Error] ' . $e->getMessage());
        flash_set('error', 'Gagal memuat data barang untuk diedit.');
    }
}

$items = [];
$allItems = [];
$recentMovements = [];
$totalItems = 0;
$lowStockItems = 0;
$itemLoadError = false;
$movementLoadError = false;
try {
    $where = [];
    $params = [];
    if ($categoryFilter !== '') {
        $where[] = 'category = :category';
        $params['category'] = $categoryFilter;
    }
    if ($q !== '') {
        $where[] = '(name LIKE :q_name OR device_series LIKE :q_series OR variant LIKE :q_variant)';
        $params['q_name'] = '%' . $q . '%';
        $params['q_series'] = '%' . $q . '%';
        $params['q_variant'] = '%' . $q . '%';
    }
    $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

    $listStmt = $pdo->prepare("SELECT * FROM inventory_items {$whereSql} ORDER BY category ASC, name ASC, device_series ASC, variant ASC");
    $listStmt->execute($params);
    $items = $listStmt->fetchAll();

    $stats = $pdo->query(
        'SELECT COUNT(*) AS total_items,
                SUM(CASE WHEN stock_quantity <= minimum_stock THEN 1 ELSE 0 END) AS low_stock
         FROM inventory_items'
    )->fetch();
    if ($stats) {
        $totalItems = (int)$stats['total_items'];
        $lowStockItems = (int)$stats['low_stock'];
    }

    $allItems = $pdo->query(
        'SELECT id, category, name, device_series, variant, unit, stock_quantity
         FROM inventory_items
         ORDER BY category ASC, name ASC, device_series ASC, variant ASC'
    )->fetchAll();
} catch (Throwable $e) {
    error_log('[RK PhoneCare Inventory List Error] ' . $e->getMessage());
    $itemLoadError = true;
}

try {
    $recentMovements = $pdo->query(
        'SELECT m.*, i.name AS item_name, i.variant AS item_variant, i.unit, u.name AS user_name
         FROM inventory_movements m
         INNER JOIN inventory_items i ON i.id = m.inventory_item_id
         LEFT JOIN users u ON u.id = m.user_id
         ORDER BY m.id DESC
         LIMIT 12'
    )->fetchAll();
} catch (Throwable $e) {
    error_log('[RK PhoneCare Inventory History Error] ' . $e->getMessage());
    $movementLoadError = true;
}

if ($itemLoadError) {
    flash_set('error', 'Gagal memuat data inventori. Pastikan migrasi database inventori sudah dijalankan.');
} elseif ($movementLoadError) {
    flash_set('error', 'Gagal memuat riwayat transaksi stok.');
}

require_once __DIR__ . '/../includes/admin-header.php';
?>

<section class="stats-grid" aria-label="Ringkasan Inventori">
    <div class="stat-card is-highlight">
        <div class="stat-label">JENIS BARANG</div>
        <div class="stat-value mono"><?= $totalItems ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">PERLU RESTOK</div>
        <div class="stat-value mono"><?= $lowStockItems ?></div>
    </div>
</section>

<form method="get" action="<?= e(url('admin/inventory.php')) ?>" class="filter-bar">
    <div class="filter-group is-wide">
        <label for="inventorySearch" class="form-label">Cari Barang</label>
        <input type="search" id="inventorySearch" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Cari nama barang, kode (TG/USB), atau seri HP (Oppo A3s)">
    </div>
    <div class="filter-group">
        <label for="inventoryCategory" class="form-label">Jenis</label>
        <select id="inventoryCategory" name="category" class="form-control">
            <option value="">Semua jenis</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= e($category) ?>" <?= $categoryFilter === $category ? 'selected' : '' ?>><?= e($category) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-yellow">Cari</button>
    <a href="<?= e(url('admin/inventory.php')) ?>" class="btn btn-outline">Reset</a>
</form>

<div class="admin-grid-2">
    <section class="panel-card">
        <div class="panel-card-header">
            <h2 class="panel-title">Daftar Inventori (<?= count($items) ?>)</h2>
        </div>

        <?php if ($itemLoadError): ?>
            <div class="empty-inline">Data inventori belum dapat ditampilkan. Jalankan migrasi database terlebih dahulu.</div>
        <?php elseif (empty($items)): ?>
            <div class="empty-inline">Belum ada barang. Tambahkan aksesori atau komponen melalui formulir di samping.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table responsive-table">
                    <thead>
                        <tr>
                            <th>Barang</th>
                            <th>Jenis</th>
                            <th>Harga Jual</th>
                            <th>Stok</th>
                            <th>Batas Minimum</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <?php $isLowStock = (int)$item['stock_quantity'] <= (int)$item['minimum_stock']; ?>
                            <tr>
                                <td data-label="Barang">
                                    <div style="font-weight:700;"><?= e($item['name']) ?></div>
                                    <?php if (!empty($item['device_series'])): ?>
                                        <div class="text-muted" style="font-size:0.82rem;">Seri HP: <?= e($item['device_series']) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($item['variant'])): ?>
                                        <div class="text-muted" style="font-size:0.82rem;">Tipe: <?= e($item['variant']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Jenis"><span class="badge badge-gray"><?= e($item['category']) ?></span></td>
                                <td data-label="Harga Jual"><?= e(format_rupiah($item['price'])) ?></td>
                                <td data-label="Stok">
                                    <span class="badge <?= $isLowStock ? 'badge-outline-yellow' : 'badge-yellow' ?>">
                                        <?= (int)$item['stock_quantity'] ?> <?= e($item['unit']) ?>
                                    </span>
                                </td>
                                <td data-label="Batas Minimum"><?= (int)$item['minimum_stock'] ?> <?= e($item['unit']) ?></td>
                                <td data-label="Aksi">
                                    <a href="<?= e(url('admin/inventory.php?edit=' . (int)$item['id'])) ?>" class="btn btn-outline btn-xs">Edit</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel-card">
        <div class="panel-card-header">
            <h2 class="panel-title"><?= $editItem ? 'Edit Barang' : 'Tambah Barang' ?></h2>
            <?php if ($editItem): ?>
                <a href="<?= e(url('admin/inventory.php')) ?>" class="btn btn-outline btn-xs">Batal Edit</a>
            <?php endif; ?>
        </div>

        <form method="post" action="<?= e(url('admin/inventory.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_item">
            <?php if ($editItem): ?>
                <input type="hidden" name="id" value="<?= (int)$editItem['id'] ?>">
            <?php endif; ?>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="inventoryItemCategory" class="form-label">Jenis Barang <span class="req">*</span></label>
                <select id="inventoryItemCategory" name="category" class="form-control" required>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e($category) ?>" <?= ($editItem['category'] ?? 'Aksesori') === $category ? 'selected' : '' ?>><?= e($category) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="inventoryItemName" class="form-label">Nama Barang <span class="req">*</span></label>
                <input type="text" id="inventoryItemName" name="name" class="form-control" maxlength="120" value="<?= e($editItem['name'] ?? '') ?>" required placeholder="Contoh: Tempered Glass, Konektor Micro">
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="inventoryDeviceSeries" class="form-label">Seri HP yang Cocok</label>
                <input type="text" id="inventoryDeviceSeries" name="device_series" class="form-control" maxlength="160" value="<?= e($editItem['device_series'] ?? '') ?>" placeholder="Contoh: Oppo A3s, Samsung A15">
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="inventoryItemVariant" class="form-label">Tipe / Kode Barang</label>
                <input type="text" id="inventoryItemVariant" name="variant" class="form-control" maxlength="160" value="<?= e($editItem['variant'] ?? '') ?>" placeholder="Contoh: TG, USB-C, Micro USB, 2 pin">
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="inventoryItemPrice" class="form-label">Harga Jual (Rp) <span class="req">*</span></label>
                <input type="number" id="inventoryItemPrice" name="price" class="form-control" min="0" max="1000000000" step="1" value="<?= (int)($editItem['price'] ?? 0) ?>" required>
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="inventoryItemUnit" class="form-label">Satuan <span class="req">*</span></label>
                <input type="text" id="inventoryItemUnit" name="unit" class="form-control" maxlength="30" value="<?= e($editItem['unit'] ?? 'pcs') ?>" required placeholder="pcs, set, meter">
            </div>

            <div class="form-group" style="margin-bottom:18px;">
                <label for="inventoryMinimumStock" class="form-label">Batas Minimum Stok</label>
                <input type="number" id="inventoryMinimumStock" name="minimum_stock" class="form-control" min="0" max="1000000" value="<?= (int)($editItem['minimum_stock'] ?? 0) ?>" required>
                <small class="text-muted">Peringatan restok muncul saat stok mencapai batas ini.</small>
            </div>

            <button type="submit" class="btn btn-yellow" style="width:100%;">
                <?= $editItem ? 'Simpan Perubahan' : 'Tambah Barang' ?>
            </button>
        </form>
    </section>
</div>

<div class="admin-grid-2" style="margin-top:20px;">
    <section class="panel-card">
        <div class="panel-card-header">
            <h2 class="panel-title">Catat Transaksi Stok</h2>
        </div>
        <?php if (empty($allItems)): ?>
            <div class="empty-inline">Tambahkan barang terlebih dahulu sebelum mencatat transaksi.</div>
        <?php else: ?>
            <form method="post" action="<?= e(url('admin/inventory.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="move_stock">

                <div class="form-group" style="margin-bottom:14px;">
                    <label for="movementItem" class="form-label">Barang <span class="req">*</span></label>
                    <select id="movementItem" name="item_id" class="form-control" required>
                        <option value="">Pilih barang</option>
                        <?php foreach ($allItems as $item): ?>
                            <option value="<?= (int)$item['id'] ?>">
                                <?= e($item['category'] . ' — ' . $item['name'] . (!empty($item['device_series']) ? ' (' . $item['device_series'] . ')' : '') . (!empty($item['variant']) ? ' / ' . $item['variant'] : '') . ' | Stok: ' . $item['stock_quantity'] . ' ' . $item['unit']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="admin-grid-equal">
                    <div class="form-group" style="margin-bottom:14px;">
                        <label for="movementType" class="form-label">Jenis Transaksi</label>
                        <select id="movementType" name="movement_type" class="form-control" required>
                            <option value="Masuk">Stok Masuk</option>
                            <option value="Keluar">Stok Keluar</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:14px;">
                        <label for="movementQuantity" class="form-label">Jumlah</label>
                        <input type="number" id="movementQuantity" name="quantity" class="form-control" min="1" max="1000000" required>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:18px;">
                    <label for="movementNote" class="form-label">Catatan</label>
                    <input type="text" id="movementNote" name="note" class="form-control" maxlength="255" placeholder="Contoh: pembelian supplier atau dipakai untuk servis">
                </div>

                <button type="submit" class="btn btn-yellow" style="width:100%;">Simpan Transaksi Stok</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="panel-card">
        <div class="panel-card-header">
            <h2 class="panel-title">Riwayat Stok Terbaru</h2>
        </div>
        <?php if ($movementLoadError): ?>
            <div class="empty-inline">Riwayat transaksi belum dapat ditampilkan.</div>
        <?php elseif (empty($recentMovements)): ?>
            <div class="empty-inline">Belum ada transaksi stok.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table responsive-table">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Barang</th>
                            <th>Transaksi</th>
                            <th>Perubahan Stok</th>
                            <th>Admin</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentMovements as $movement): ?>
                            <tr>
                                <td data-label="Waktu"><?= e(format_date_id((string)$movement['created_at'], true, true)) ?></td>
                                <td data-label="Barang">
                                    <div style="font-weight:700;"><?= e($movement['item_name']) ?></div>
                                    <?php if (!empty($movement['item_variant'])): ?>
                                        <div class="text-muted" style="font-size:0.82rem;"><?= e($movement['item_variant']) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($movement['note'])): ?>
                                        <div class="text-muted" style="font-size:0.78rem;"><?= e($movement['note']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Transaksi">
                                    <span class="badge <?= $movement['movement_type'] === 'Masuk' ? 'badge-yellow' : 'badge-gray' ?>">
                                        <?= e($movement['movement_type']) ?> <?= (int)$movement['quantity'] ?>
                                    </span>
                                </td>
                                <td data-label="Perubahan Stok"><?= (int)$movement['stock_before'] ?> → <?= (int)$movement['stock_after'] ?> <?= e($movement['unit']) ?></td>
                                <td data-label="Admin"><?= e($movement['user_name'] ?: 'Admin tidak tersedia') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
