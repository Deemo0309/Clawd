<?php
session_start();
require_once "../../dbconnect.php";

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    header("Location: ../../login.php");
    exit();
}

if (isset($conn) && !isset($pdo)) {
    $pdo = $conn;
}

if (!isset($pdo)) {
    die("Database connection not found.");
}

$error = '';
$success = '';

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $reviewId = (int)($_POST['review_id'] ?? 0);
        $adminReply = trim($_POST['admin_reply'] ?? '');

        if ($reviewId <= 0) {
            throw new Exception("Invalid review ID.");
        }

        $stmt = $pdo->prepare("
            UPDATE product_reviews
            SET admin_reply = ?, admin_reply_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$adminReply, $reviewId]);

        $success = "Reply saved successfully.";
    }

    $stmt = $pdo->prepare("
        SELECT 
            pr.id,
            pr.product_id,
            pr.name,
            pr.email,
            pr.rating,
            pr.title,
            pr.content,
            pr.media_path,
            pr.created_at,
            pr.admin_reply,
            pr.admin_reply_at,
            p.product_name,
            p.image_path
        FROM product_reviews pr
        LEFT JOIN product p ON pr.product_id = p.id
        ORDER BY pr.created_at DESC, pr.id DESC
    ");
    $stmt->execute();
    $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    $error = $e->getMessage();
}

$page_title = "Manage Reviews";
include "../_head_panel.php";
?>

<div class="card" style="margin-bottom:20px;">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;">
        <h2 style="margin:0;">Manage Product Reviews</h2>

        <a href="manage_product.php" class="btn btn-secondary">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
    </div>
</div>

<?php if ($error): ?>
    <div class="card" style="margin-bottom:20px;border:1px solid #f2b2b2;background:#fff1f1;">
        <div class="card-body" style="color:#b42318;">
            <?= h($error) ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($success): ?>
    <div class="card" style="margin-bottom:20px;border:1px solid #abefc6;background:#ecfdf3;">
        <div class="card-body" style="color:#027a48;">
            <?= h($success) ?>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <?php if (empty($reviews)): ?>
            <div style="padding:20px;color:#8b6b55;">No reviews found.</div>
        <?php else: ?>
            <div style="display:flex;flex-direction:column;gap:18px;">
                <?php foreach ($reviews as $row): ?>
                    <div style="border:1px solid #eadfd4;border-radius:16px;padding:18px;background:#fffaf6;">
                        <div style="display:grid;grid-template-columns:100px 1fr;gap:16px;align-items:start;">
                            
                            <div>
                                <?php if (!empty($row['image_path'])): ?>
                                    <img src="../../<?= h(ltrim(str_replace('\\','/',$row['image_path']), '/')) ?>"
                                         alt="Product"
                                         style="width:100px;height:100px;object-fit:cover;border-radius:12px;border:1px solid #eadfd4;">
                                <?php else: ?>
                                    <div style="width:100px;height:100px;display:flex;align-items:center;justify-content:center;border-radius:12px;border:1px solid #eadfd4;background:#faf7f4;color:#999;">
                                        No Image
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div>
                                <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:10px;">
                                    <div>
                                        <div style="font-size:18px;font-weight:800;color:#5f4634;">
                                            <?= h($row['product_name'] ?: 'Unknown Product') ?>
                                        </div>
                                        <div style="font-size:13px;color:#8b6b55;">
                                            Product ID: <?= (int)$row['product_id'] ?>
                                        </div>
                                    </div>

                                    <div style="font-size:13px;color:#8b6b55;">
                                        <?= h($row['created_at']) ?>
                                    </div>
                                </div>

                                <div style="margin-bottom:8px;">
                                    <strong><?= h($row['name']) ?></strong>
                                    <span style="color:#8b6b55;">(<?= h($row['email']) ?>)</span>
                                </div>

                                <div style="margin-bottom:8px;color:#6b2c00;font-weight:700;">
                                    Rating: <?= (int)$row['rating'] ?>/5
                                </div>

                                <div style="margin-bottom:8px;font-weight:700;">
                                    <?= h($row['title']) ?>
                                </div>

<div style="margin-bottom:14px;line-height:1.6;color:#333;">
    <?= nl2br(h($row['content'])) ?>
</div>

<?php if (!empty($row['media_path'])): ?>
    <div style="margin-bottom:14px;">
        <img src="../../<?= h(ltrim(str_replace('\\','/',$row['media_path']), '/')) ?>"
             alt="Review Image"
             style="max-width:180px;border-radius:10px;border:1px solid #eadfd4;">
    </div>
<?php endif; ?>

                                <form method="POST">
                                    <input type="hidden" name="review_id" value="<?= (int)$row['id'] ?>">

                                    <label style="display:block;margin-bottom:8px;font-weight:700;color:#5f4634;">
                                        <?= !empty($row['admin_reply']) ? 'Edit Reply' : 'Reply to Review' ?>
                                    </label>

                                    <textarea
                                        name="admin_reply"
                                        rows="4"
                                        placeholder="Write admin reply here..."
                                        style="width:100%;padding:12px 14px;border-radius:12px;border:1px solid #ddd;resize:vertical;box-sizing:border-box;"><?= h($row['admin_reply'] ?? '') ?></textarea>

                                    <div style="margin-top:12px;">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fa-solid fa-reply"></i>
                                            <?= !empty($row['admin_reply']) ? 'Update Reply' : 'Send Reply' ?>
                                        </button>
                                    </div>
                                </form>
                            </div>

                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include "../_foot_panel.php"; ?>