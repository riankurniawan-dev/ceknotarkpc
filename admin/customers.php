<?php
/**
 * Admin Customers Management (CRUD Pelanggan)
 * Search by Nama, Nomor WhatsApp, or Nomor Nota.
 */

declare(strict_types=1);

$adminPageTitle = 'Pelanggan';
$adminActiveMenu = 'customers';

require_once __DIR__ . '/../includes/auth.php';
$currentAdmin = require_admin();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save') {
        $editId = validate_id($_POST['id'] ?? null);
        $name = trim((string)($_POST['name'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));

        if ($name === '' || !is_valid_phone($phone)) {
            flash_set('error', 'Nama pelanggan wajib diisi dan nomor WhatsApp harus valid (9-15 digit).');
            redirect('admin/customers.php' . ($editId ? '?edit=' . $editId : ''));
        }

        $normPhone = normalize_phone($phone);

        try {
            if ($editId !== null) {
                $stmt = $pdo->prepare('UPDATE customers SET name = :name, phone = :phone, address = :addr WHERE id = :id');
                $stmt->execute([
                    'name'  => $name,
                    'phone' => $normPhone,
                    'addr'  => $address !== '' ? $address : null,
                    'id'    => $editId,
                ]);
                flash_set('success', 'Data pelanggan berhasil diperbarui.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO customers (name, phone, address) VALUES (:name, :phone, :addr)');
                $stmt->execute([
                    'name'  => $name,
                    'phone' => $normPhone,
                    'addr'  => $address !== '' ? $address : null,
                ]);
                flash_set('success', 'Pelanggan baru berhasil ditambahkan.');
            }
        } catch (Throwable $e) {
            error_log('[RK PhoneCare Customers Save Error] ' . $e->getMessage());
            flash_set('error', 'Gagal menyimpan data pelanggan.');
        }
        redirect('admin/customers.php');
    } elseif ($action === 'delete') {
        $delId = validate_id($_POST['id'] ?? null);
        if ($delId !== null) {
            try {
                $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM service_orders WHERE customer_id = :id');
                $cntStmt->execute(['id' => $delId]);
                if ((int)$cntStmt->fetchColumn() > 0) {
                    flash_set('error', 'Pelanggan tidak dapat dihapus karena sudah memiliki riwayat nota service.');
                } else {
                    $delStmt = $pdo->prepare('DELETE FROM customers WHERE id = :id');
                    $delStmt->execute(['id' => $delId]);
                    flash_set('success', 'Pelanggan berhasil dihapus.');
                }
            } catch (Throwable $e) {
                error_log('[RK PhoneCare Customers Delete Error] ' . $e->getMessage());
                flash_set('error', 'Gagal menghapus pelanggan.');
            }
        }
        redirect('admin/customers.php');
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$editId = validate_id($_GET['edit'] ?? null);
$editCustomer = null;

if ($editId !== null) {
    $eStmt = $pdo->prepare('SELECT * FROM customers WHERE id = :id LIMIT 1');
    $eStmt->execute(['id' => $editId]);
    $editCustomer = $eStmt->fetch() ?: null;
}

$perPage = 12;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

$customers = [];
$totalRows = 0;
$totalPages = 1;

try {
    $whereSql = '';
    $params = [];
    if ($q !== '') {
        $like = '%' . $q . '%';
        $whereSql = 'WHERE (c.name LIKE :q1 OR c.phone LIKE :q2 OR EXISTS (SELECT 1 FROM service_orders so WHERE so.customer_id = c.id AND so.invoice_number LIKE :q3))';
        $params = ['q1' => $like, 'q2' => $like, 'q3' => $like];
    }

    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM customers c {$whereSql}");
    $cStmt->execute($params);
    $totalRows = (int)$cStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    $sql = "SELECT c.*,
                COUNT(o.id) AS total_service,
                MAX(o.received_at) AS last_service_at
            FROM customers c
            LEFT JOIN service_orders o ON o.customer_id = c.id
            {$whereSql}
            GROUP BY c.id
            ORDER BY c.id DESC
            LIMIT {$perPage} OFFSET {$offset}";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $customers = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log('[RK PhoneCare Customers List Error] ' . $e->getMessage());
}

require_once __DIR__ . '/../includes/admin-header.php';
?>

<form method="get" action="<?= e(url('admin/customers.php')) ?>" class="filter-bar">
    <div class="filter-group is-wide">
        <label for="custSearch" class="form-label">Cari Pelanggan</label>
        <input type="text" id="custSearch" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Cari berdasarkan Nama, Nomor WhatsApp, atau Nomor Nota...">
    </div>
    <button type="submit" class="btn btn-yellow">Cari</button>
    <a href="<?= e(url('admin/customers.php')) ?>" class="btn btn-outline">Reset</a>
</form>

<div class="admin-grid-2">
    <!-- Customer Table -->
    <section class="panel-card">
        <div class="panel-card-header">
            <h2 class="panel-title">Daftar Pelanggan (<?= $totalRows ?>)</h2>
        </div>

        <?php if (empty($customers)): ?>
            <div class="empty-inline">Belum ada data pelanggan.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table responsive-table">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>No. WhatsApp</th>
                            <th>Total Service</th>
                            <th>Service Terakhir</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($customers as $cust): ?>
                            <tr>
                                <td data-label="Nama">
                                    <div style="font-weight:700;"><?= e($cust['name']) ?></div>
                                    <?php if (!empty($cust['address'])): ?>
                                        <div class="text-muted" style="font-size:0.78rem;"><?= e($cust['address']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="No. WhatsApp" class="mono"><?= e($cust['phone']) ?></td>
                                <td data-label="Total Service">
                                    <span class="badge <?= (int)$cust['total_service'] > 0 ? 'badge-outline-yellow' : 'badge-gray' ?>">
                                        <?= (int)$cust['total_service'] ?> Nota
                                    </span>
                                </td>
                                <td data-label="Service Terakhir">
                                    <?= !empty($cust['last_service_at']) ? e(format_date_id((string)$cust['last_service_at'], false, true)) : '<span class="text-muted">-</span>' ?>
                                </td>
                                <td data-label="Aksi">
                                    <div class="table-actions">
                                        <a href="<?= e(url('admin/order-create.php?customer_id=' . (int)$cust['id'])) ?>" class="btn btn-yellow btn-xs">+ Nota</a>
                                        <a href="<?= e(url('admin/customers.php?edit=' . (int)$cust['id'])) ?>" class="btn btn-outline btn-xs">Edit</a>
                                        <?php if ((int)$cust['total_service'] === 0): ?>
                                            <form method="post" action="<?= e(url('admin/customers.php')) ?>" style="display:inline;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$cust['id'] ?>">
                                                <button type="submit"
                                                        class="btn btn-danger-outline btn-xs"
                                                        data-confirm="Hapus data pelanggan <?= e($cust['name']) ?> secara permanen?"
                                                        data-confirm-title="Hapus Pelanggan"
                                                        data-confirm-btn="Ya, Hapus"
                                                        data-confirm-variant="danger">Hapus</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <span>Halaman <?= $page ?> dari <?= $totalPages ?></span>
                    <div class="pagination-links">
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <a href="<?= e(url('admin/customers.php?' . http_build_query(array_filter(['q' => $q ?: null, 'page' => $p > 1 ? $p : null])))) ?>"
                               class="page-link <?= $p === $page ? 'is-active' : '' ?>"><?= $p ?></a>
                        <?php endfor; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <!-- Add / Edit Customer Form -->
    <section class="panel-card">
        <div class="panel-card-header">
            <h2 class="panel-title"><?= $editCustomer ? 'Edit Pelanggan' : 'Tambah Pelanggan' ?></h2>
            <?php if ($editCustomer): ?>
                <a href="<?= e(url('admin/customers.php')) ?>" class="btn btn-outline btn-xs">Batal Edit</a>
            <?php endif; ?>
        </div>

        <form method="post" action="<?= e(url('admin/customers.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <?php if ($editCustomer): ?>
                <input type="hidden" name="id" value="<?= (int)$editCustomer['id'] ?>">
            <?php endif; ?>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="custName" class="form-label">Nama Lengkap <span class="req">*</span></label>
                <input type="text" id="custName" name="name" class="form-control" value="<?= e($editCustomer['name'] ?? '') ?>" required placeholder="Contoh: Rian Kurniawan">
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label for="custPhone" class="form-label">Nomor WhatsApp <span class="req">*</span></label>
                <input type="tel" id="custPhone" name="phone" class="form-control mono" value="<?= e($editCustomer['phone'] ?? '') ?>" required placeholder="Contoh: 082396024774">
            </div>

            <div class="form-group" style="margin-bottom:18px;">
                <label for="custAddress" class="form-label">Alamat (Opsional)</label>
                <textarea id="custAddress" name="address" class="form-control" placeholder="Alamat lengkap pelanggan"><?= e($editCustomer['address'] ?? '') ?></textarea>
            </div>

            <button type="submit"
                    class="btn btn-yellow"
                    style="width:100%;"
                    data-confirm="<?= $editCustomer ? 'Simpan perubahan data pelanggan ini?' : 'Tambahkan pelanggan baru ini?' ?>"
                    data-confirm-title="<?= $editCustomer ? 'Simpan Perubahan' : 'Tambah Pelanggan' ?>"
                    data-confirm-btn="Ya, Simpan">
                <?= $editCustomer ? 'Simpan Perubahan' : 'Tambah Pelanggan' ?>
            </button>
        </form>
    </section>
</div>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
