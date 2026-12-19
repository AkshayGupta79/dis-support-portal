<?php 
// DEBUG: Log every request with full details
$debug_line = "[" . date('Y-m-d H:i:s') . "] METHOD=" . $_SERVER['REQUEST_METHOD'] 
    . " | CONTENT_TYPE=" . ($_SERVER['CONTENT_TYPE'] ?? 'N/A') 
    . " | CONTENT_LENGTH=" . ($_SERVER['CONTENT_LENGTH'] ?? 'N/A')
    . "\n  POST_KEYS=" . implode(',', array_keys($_POST))
    . " | FILES_KEYS=" . implode(',', array_keys($_FILES))
    . " | POST_COUNT=" . count($_POST) 
    . " | RAW_INPUT_LEN=" . strlen(file_get_contents('php://input'))
    . "\n  FULL_POST=" . json_encode($_POST)
    . "\n\n";
file_put_contents(__DIR__ . '/product_debug.log', $debug_line, FILE_APPEND);

include('header.php');

// IMAGE COMPRESSION AND RESIZING UTILITY
function compress_and_resize_image($source_path, $target_path, $max_width = 800, $max_height = 800, $quality = 75) {
    $info = @getimagesize($source_path);
    if ($info === false) {
        return false;
    }
    
    $mime = $info['mime'];
    $width = $info[0];
    $height = $info[1];
    
    $new_width = $width;
    $new_height = $height;
    
    if ($width > $max_width || $height > $max_height) {
        $ratio = $width / $height;
        if ($new_width / $max_width > $new_height / $max_height) {
            $new_width = $max_width;
            $new_height = round($max_width / $ratio);
        } else {
            $new_height = $max_height;
            $new_width = round($max_height * $ratio);
        }
    }
    
    switch ($mime) {
        case 'image/jpeg':
        case 'image/jpg':
            $image = @imagecreatefromjpeg($source_path);
            break;
        case 'image/png':
            $image = @imagecreatefrompng($source_path);
            break;
        case 'image/gif':
            $image = @imagecreatefromgif($source_path);
            break;
        default:
            return false;
    }
    
    if (!$image) {
        return false;
    }
    
    $new_image = imagecreatetruecolor($new_width, $new_height);
    
    if ($mime == 'image/png' || $mime == 'image/gif') {
        imagealphablending($new_image, false);
        imagesavealpha($new_image, true);
        $transparent = imagecolorallocatealpha($new_image, 255, 255, 255, 127);
        imagefilledrectangle($new_image, 0, 0, $new_width, $new_height, $transparent);
    }
    
    imagecopyresampled($new_image, $image, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
    
    $result = false;
    switch ($mime) {
        case 'image/jpeg':
        case 'image/jpg':
            $result = imagejpeg($new_image, $target_path, $quality);
            break;
        case 'image/png':
            $result = imagepng($new_image, $target_path, 6);
            break;
        case 'image/gif':
            $result = imagegif($new_image, $target_path);
            break;
    }
    
    imagedestroy($image);
    imagedestroy($new_image);
    
    return $result;
}

// PRODUCT IMAGE UPLOAD & COMPRESSION HANDLER (Allows up to 25MB initial size and auto-compresses)
function upload_product_image($file_array, $target_dir = '../img/') {
    if (!isset($file_array) || $file_array['error'] !== UPLOAD_ERR_OK) {
        return false;
    }
    
    $file_name = $file_array['name'];
    $file_tmp = $file_array['tmp_name'];
    $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    
    $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];
    if (!in_array($file_ext, $allowed_extensions)) {
        return ['error' => 'Invalid file format. Allowed formats: JPG, JPEG, PNG, GIF.'];
    }
    
    // Allow up to 25MB initial size because we automatically compress it right after
    if ($file_array['size'] > 25 * 1024 * 1024) {
        return ['error' => 'Image file size is too large (max 25MB allowed).'];
    }
    
    $check = @getimagesize($file_tmp);
    if ($check === false) {
        return ['error' => 'Uploaded file is not a valid image.'];
    }
    
    $new_file_name = date('YmdHis') . '_' . uniqid() . '.' . $file_ext;
    $target_path = $target_dir . $new_file_name;
    
    if (move_uploaded_file($file_tmp, $target_path)) {
        // Compress and resize in-place (Max 800x800, 75% quality)
        compress_and_resize_image($target_path, $target_path, 800, 800, 75);
        return ['filename' => $new_file_name];
    }
    
    return ['error' => 'Failed to save uploaded file.'];
}

// INSERT / UPDATE PRODUCT
require_once __DIR__ . '/../includes/activity_helper.php';
core_ensure_schema($con);

if (isset($_POST['save_product'])) {
    $sno = trim($_POST['sno']);
    $name = trim((string)($_POST['name'] ?? ''));
    $price = trim((string)($_POST['price'] ?? '0'));
    $detail = trim((string)($_POST['detail'] ?? ''));
    $availability = isset($_POST['availability']) ? intval($_POST['availability']) : 1;
    $category = trim((string)($_POST['category'] ?? 'Other'));
    $stock_qty = max(0, (int)($_POST['stock_qty'] ?? 0));
    $is_ecom = isset($_POST['is_ecommerce_visible']) ? 1 : 0;

    // IMAGE UPLOAD HANDLING
    $image = "";
    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $upload = upload_product_image($_FILES['image'], '../img/');
        if (isset($upload['error'])) {
            echo "<script>alert('" . htmlspecialchars($upload['error'], ENT_QUOTES) . "'); window.history.back();</script>";
            exit();
        }
        $image = $upload['filename'];
    }

    $admin_id = (int)($u_user_id ?? 1);
    if (empty($sno)) {
        // ADD NEW PRODUCT
        $stmt = $con->prepare("INSERT INTO `product` (`name`, `image`, `price`, `detail`, `availability`, `category`, `stock_qty`, `is_ecommerce_visible`) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssisii", $name, $image, $price, $detail, $availability, $category, $stock_qty, $is_ecom);
        $stmt->execute();
        $new_pid = (int)$con->insert_id;
        $stmt->close();
        if ($new_pid > 0 && function_exists('ensure_entity_arn')) {
            ensure_entity_arn($con, 'product', $new_pid, ['name' => $name]);
        }
        log_activity($con, 'Admin', $admin_id, 'product_created', 'product', $new_pid, null, ['name' => $name, 'category' => $category, 'stock_qty' => $stock_qty]);
        echo "<script>window.location.href='product.php?success=add';</script>";
    } else {
        // EDIT EXISTING PRODUCT
        if (!empty($image)) {
            $old_q = mysqli_query($con, "SELECT `image` FROM `product` WHERE `sno`=" . (int)$sno);
            if ($old_row = mysqli_fetch_assoc($old_q)) {
                $old_img = $old_row['image'];
                if (!empty($old_img) && file_exists('../img/' . $old_img)) {
                    @unlink('../img/' . $old_img);
                }
            }
            $stmt = $con->prepare("UPDATE `product` SET `name`=?, `image`=?, `price`=?, `detail`=?, `availability`=?, `category`=?, `stock_qty`=?, `is_ecommerce_visible`=? WHERE `sno`=?");
            $stmt->bind_param("ssssisiii", $name, $image, $price, $detail, $availability, $category, $stock_qty, $is_ecom, $sno);
        } else {
            $stmt = $con->prepare("UPDATE `product` SET `name`=?, `price`=?, `detail`=?, `availability`=?, `category`=?, `stock_qty`=?, `is_ecommerce_visible`=? WHERE `sno`=?");
            $stmt->bind_param("sssisiii", $name, $price, $detail, $availability, $category, $stock_qty, $is_ecom, $sno);
        }
        $stmt->execute();
        $stmt->close();
        log_activity($con, 'Admin', $admin_id, 'product_updated', 'product', (int)$sno, null, ['name' => $name, 'category' => $category, 'stock_qty' => $stock_qty]);
        echo "<script>window.location.href='product.php?success=update';</script>";
    }
    exit();
}

// TOGGLE AVAILABILITY QUICK ACTION
if (isset($_GET['toggle_id'])) {
    $toggle_id = intval($_GET['toggle_id']);
    $curr_q = mysqli_query($con, "SELECT `availability` FROM `product` WHERE `sno`='$toggle_id'");
    if ($curr_row = mysqli_fetch_assoc($curr_q)) {
        $new_val = $curr_row['availability'] == 1 ? 0 : 1;
        mysqli_query($con, "UPDATE `product` SET `availability`='$new_val' WHERE `sno`='$toggle_id'");
        echo "<script>window.location.href='product.php?success=toggle';</script>";
    }
    exit();
}

// DELETE PRODUCT
if (isset($_GET['did'])) {
    $did = intval($_GET['did']);
    $old_q = mysqli_query($con, "SELECT `image` FROM `product` WHERE `sno`='$did'");
    if ($old_row = mysqli_fetch_assoc($old_q)) {
        $old_img = $old_row['image'];
        if (!empty($old_img) && file_exists('../img/' . $old_img)) {
            @unlink('../img/' . $old_img);
        }
    }
    mysqli_query($con, "DELETE FROM `product` WHERE `sno`='$did'");
    echo "<script>window.location.href='product.php?success=delete';</script>";
    exit();
}

// FETCH COUNTS & PRODUCTS BASED ON AVAILABILITY FILTER
$availability_filter = isset($_GET['avail']) ? trim($_GET['avail']) : 'all';

$total_q = mysqli_query($con, "SELECT COUNT(*) as count FROM `product`");
$total_count = mysqli_fetch_assoc($total_q)['count'];

$avail_q = mysqli_query($con, "SELECT COUNT(*) as count FROM `product` WHERE `availability`='1'");
$avail_count = mysqli_fetch_assoc($avail_q)['count'];

$unavail_q = mysqli_query($con, "SELECT COUNT(*) as count FROM `product` WHERE `availability`='0'");
$unavail_count = mysqli_fetch_assoc($unavail_q)['count'];

if ($availability_filter === '1') {
    $products_query = mysqli_query($con, "SELECT * FROM `product` WHERE `availability`='1' ORDER BY `sno` DESC");
    $page_subtitle = "Showing Available Products";
} elseif ($availability_filter === '0') {
    $products_query = mysqli_query($con, "SELECT * FROM `product` WHERE `availability`='0' ORDER BY `sno` DESC");
    $page_subtitle = "Showing Unavailable Products";
} else {
    $products_query = mysqli_query($con, "SELECT * FROM `product` ORDER BY `sno` DESC");
    $page_subtitle = "Showing All Products";
}
?>

<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">

            <!-- PAGE HEADER -->
            <div class="row">
                <div class="col-12">
                    <div class="page-title-box d-sm-flex align-items-center justify-content-between bg-transparent">
                        <h4 class="mb-sm-0 text-uppercase fw-bold text-dark" style="letter-spacing: 0.5px;">Manage Products</h4>
                        <div class="page-title-right">
                            <ol class="breadcrumb m-0">
                                <li class="breadcrumb-item"><a href="index.php">Admin</a></li>
                                <li class="breadcrumb-item active">Products</li>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SUCCESS ALERTS -->
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show shadow-sm border-0 mb-4" role="alert" style="background: rgba(16, 185, 129, 0.15); border-left: 4px solid #10b981 !important;">
                    <i class="ri-checkbox-circle-line align-middle me-2 fs-16 text-success"></i>
                    <strong class="text-success">
                        <?php 
                            if ($_GET['success'] == 'add') echo "Product added successfully!";
                            elseif ($_GET['success'] == 'update') echo "Product updated successfully!";
                            elseif ($_GET['success'] == 'delete') echo "Product deleted successfully!";
                            elseif ($_GET['success'] == 'toggle') echo "Availability status updated!";
                        ?>
                    </strong>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <!-- STATS CARDS -->
            <div class="row mb-4 g-3">
                <div class="col-md-4">
                    <div class="card shadow-sm border-0" style="border-radius: 14px; background: #ffffff !important;">
                        <div class="card-body p-3 d-flex align-items-center justify-content-between">
                            <div>
                                <p class="text-uppercase fw-semibold fs-12 mb-1" style="color: #64748b !important; letter-spacing: 0.5px;">Total Products</p>
                                <h3 class="fw-bold mb-0" style="color: #1e293b !important; font-size: 24px;"><?php echo $total_count; ?></h3>
                            </div>
                            <div class="avatar-sm flex-shrink-0">
                                <span class="avatar-title rounded-circle fs-20" style="background: rgba(79, 70, 229, 0.12) !important; color: #4f46e5 !important; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center;">
                                    <i class="ri-shopping-bag-3-line"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card shadow-sm border-0" style="border-radius: 14px; background: #ffffff !important;">
                        <div class="card-body p-3 d-flex align-items-center justify-content-between">
                            <div>
                                <p class="text-uppercase fw-semibold fs-12 mb-1" style="color: #64748b !important; letter-spacing: 0.5px;">Available Items</p>
                                <h3 class="fw-bold mb-0" style="color: #10b981 !important; font-size: 24px;"><?php echo $avail_count; ?></h3>
                            </div>
                            <div class="avatar-sm flex-shrink-0">
                                <span class="avatar-title rounded-circle fs-20" style="background: rgba(16, 185, 129, 0.12) !important; color: #10b981 !important; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center;">
                                    <i class="ri-checkbox-circle-line"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card shadow-sm border-0" style="border-radius: 14px; background: #ffffff !important;">
                        <div class="card-body p-3 d-flex align-items-center justify-content-between">
                            <div>
                                <p class="text-uppercase fw-semibold fs-12 mb-1" style="color: #64748b !important; letter-spacing: 0.5px;">Unavailable Items</p>
                                <h3 class="fw-bold mb-0" style="color: #ef4444 !important; font-size: 24px;"><?php echo $unavail_count; ?></h3>
                            </div>
                            <div class="avatar-sm flex-shrink-0">
                                <span class="avatar-title rounded-circle fs-20" style="background: rgba(239, 68, 68, 0.12) !important; color: #ef4444 !important; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center;">
                                    <i class="ri-close-circle-line"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- AVAILABILITY FILTER NAV TABS -->
            <ul class="nav nav-pills nav-custom nav-custom-light mb-3" role="tablist">
                <li class="nav-item">
                    <a class="nav-link <?php echo ($availability_filter == 'all' || empty($availability_filter)) ? 'active' : ''; ?> px-3 py-2 fw-medium" href="product.php?avail=all">
                        <i class="ri-shopping-bag-3-line me-1 align-middle"></i> All Products 
                        <span class="badge bg-secondary ms-1"><?php echo $total_count; ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $availability_filter === '1' ? 'active' : ''; ?> px-3 py-2 fw-medium" href="product.php?avail=1">
                        <i class="ri-checkbox-circle-line me-1 align-middle"></i> Available Only 
                        <span class="badge bg-success ms-1"><?php echo $avail_count; ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $availability_filter === '0' ? 'active' : ''; ?> px-3 py-2 fw-medium" href="product.php?avail=0">
                        <i class="ri-close-circle-line me-1 align-middle"></i> Unavailable Only 
                        <span class="badge bg-danger ms-1"><?php echo $unavail_count; ?></span>
                    </a>
                </li>
            </ul>

            <!-- MAIN CONTAINER -->
            <div class="row">
                <div class="col-12">
                    <div class="card shadow-sm border-0 mb-4" style="border-radius: 16px; overflow: hidden; background: var(--vz-card-bg);">
                        <div class="card-header border-bottom-0 pt-4 px-4 bg-transparent d-flex justify-content-between align-items-center flex-wrap gap-3">
                            <div>
                                <h5 class="card-title mb-1 fw-bold text-dark">Active Products</h5>
                                <p class="text-muted mb-0 fs-13"><?php echo $page_subtitle; ?></p>
                            </div>
                            <div>
                                <button class="btn btn-primary px-4 py-2 fw-medium" style="border-radius: 8px;" data-bs-toggle="modal" data-bs-target="#productModal" onclick="openAddModal()">
                                    <i class="ri-add-line align-middle me-1"></i> Add Product
                                </button>
                            </div>
                        </div>

                        <div class="card-body p-4">
                            <div class="table-responsive">
                                <table id="productListTable" class="table table-bordered dt-responsive nowrap table-striped align-middle" style="width:100%">
                                    <thead class="table-light text-muted fs-12 text-uppercase">
                                        <tr>
                                            <th style="width: 50px;">S.No</th>
                                            <th style="width: 80px;">Image</th>
                                            <th>Product Name</th>
                                            <th>Price</th>
                                            <th>Availability</th>
                                            <th>Description</th>
                                            <th style="width: 120px;" class="text-center">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $i = 1;
                                        while ($row = mysqli_fetch_assoc($products_query)): 
                                            $img_path = !empty($row['image']) && file_exists('../img/' . $row['image']) ? '../img/' . htmlspecialchars($row['image']) : '../img/placeholder.png';
                                            $is_available = $row['availability'] == 1;
                                        ?>
                                            <tr style="transition: all 0.2s;">
                                                <td class="fw-semibold text-muted"><?php echo $i++; ?></td>
                                                <td>
                                                    <a href="<?php echo $img_path; ?>" target="_blank" class="d-inline-block">
                                                        <img src="<?php echo $img_path; ?>" class="rounded shadow-sm" style="width: 54px; height: 54px; object-fit: cover; border: 1px solid rgba(0,0,0,0.05);" alt="<?php echo htmlspecialchars($row['name']); ?>">
                                                    </a>
                                                </td>
                                                <td>
                                                    <h6 class="mb-0 fw-bold text-dark"><?php echo htmlspecialchars($row['name']); ?></h6>
                                                    <span class="badge bg-info-subtle text-info fs-11"><?php echo htmlspecialchars($row['category'] ?? 'Other'); ?></span>
                                                    <span class="badge bg-light text-dark border fs-11">Stock: <?php echo (int)($row['stock_qty'] ?? 0); ?></span>
                                                    <?php if (!empty($row['is_ecommerce_visible'])): ?><span class="badge bg-success-subtle text-success fs-11">Storefront</span><?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="text-success fw-bold fs-15">₹<?php echo number_format($row['price'], 2); ?></span>
                                                </td>
                                                <td>
                                                    <a href="product.php?toggle_id=<?php echo $row['sno']; ?>" class="text-decoration-none d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill shadow-sm toggle-btn-hover" style="<?php echo $is_available ? 'background: rgba(16, 185, 129, 0.12); border: 1.5px solid #10b981; color: #047857;' : 'background: rgba(239, 68, 68, 0.12); border: 1.5px solid #ef4444; color: #b91c1c;'; ?> transition: all 0.2s ease;" title="Click to toggle availability (Yes / No)">
                                                        <div class="form-check form-switch p-0 m-0 d-flex align-items-center" style="pointer-events: none;">
                                                            <input class="form-check-input m-0" type="checkbox" role="switch" <?php echo $is_available ? 'checked' : ''; ?> style="width: 32px; height: 17px; <?php echo $is_available ? 'background-color: #10b981; border-color: #10b981;' : 'background-color: #cbd5e1; border-color: #94a3b8;'; ?>">
                                                        </div>
                                                        <span class="fw-bold fs-12"><?php echo $is_available ? 'Yes' : 'No'; ?></span>
                                                    </a>
                                                </td>
                                                <td>
                                                    <div class="text-truncate text-muted fs-13" style="max-width: 250px;" title="<?php echo htmlspecialchars($row['detail']); ?>">
                                                        <?php echo htmlspecialchars($row['detail'] ?: '-'); ?>
                                                    </div>
                                                </td>
                                                <td class="text-center">
                                                    <div class="d-flex align-items-center justify-content-center gap-2">
                                                        <!-- EDIT BUTTON -->
                                                        <button class="btn btn-sm btn-soft-info" style="width: 32px; height: 32px; border-radius: 6px; padding:0; display:flex; align-items:center; justify-content:center;" 
                                                                onclick="openEditModal(<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8'); ?>)" 
                                                                title="Edit Product">
                                                            <i class="ri-edit-2-line fs-14"></i>
                                                        </button>
                                                        <!-- DELETE BUTTON -->
                                                        <a href="product.php?did=<?php echo $row['sno']; ?>" class="btn btn-sm btn-soft-danger" style="width: 32px; height: 32px; border-radius: 6px; padding:0; display:flex; align-items:center; justify-content:center;" 
                                                           onclick="return confirm('Are you sure you want to delete this product? This action cannot be undone.');" 
                                                           title="Delete Product">
                                                            <i class="ri-delete-bin-line fs-14"></i>
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- PRODUCT MODAL (ADD & EDIT) -->
<div class="modal fade" id="productModal" tabindex="-1" aria-labelledby="productModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="product.php" enctype="multipart/form-data">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
                <div class="modal-header px-4 pt-4 border-0">
                    <h5 class="modal-title fw-bold text-dark fs-18" id="productModalLabel">Add New Product</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4 pt-2">
                    <input type="hidden" name="sno" id="product_sno">

                    <!-- NAME -->
                    <div class="mb-3">
                        <label for="product_name" class="form-label fw-semibold text-muted fs-13">Product Name</label>
                        <input type="text" name="name" id="product_name" class="form-control px-3 py-2" placeholder="e.g. Premium CCTV Camera" style="border-radius: 8px;" required>
                    </div>

                    <!-- PRICE -->
                    <div class="mb-3">
                        <label for="product_price" class="form-label fw-semibold text-muted fs-13">Price (INR)</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-muted fw-bold">₹</span>
                            <input type="number" step="0.01" name="price" id="product_price" class="form-control px-3 py-2" placeholder="0.00" style="border-radius: 0 8px 8px 0;" required>
                        </div>
                    </div>

                    <!-- AVAILABILITY -->
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted fs-13 d-block">Availability</label>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="availability" id="avail_yes" value="1" checked>
                            <label class="form-check-label fw-medium text-dark" for="avail_yes">Yes (Available)</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="availability" id="avail_no" value="0">
                            <label class="form-check-label fw-medium text-dark" for="avail_no">No (Unavailable)</label>
                        </div>
                    </div>

                    <!-- HARDWARE E-COMMERCE FIELDS -->
                    <div class="row g-2 mb-3">
                        <div class="col-md-5">
                            <label class="form-label fw-semibold text-muted fs-13">Category</label>
                            <select name="category" id="product_category" class="form-select">
                                <?php foreach (['CCTV', 'RAM', 'SSD', 'Laptop', 'Keyboard', 'Mouse', 'Stand', 'Other'] as $cat_opt): ?>
                                    <option value="<?php echo $cat_opt; ?>"><?php echo $cat_opt; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold text-muted fs-13">Stock Qty</label>
                            <input type="number" name="stock_qty" id="product_stock_qty" class="form-control" min="0" value="0">
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="is_ecommerce_visible" id="product_ecom" value="1" checked>
                                <label class="form-check-label fs-12" for="product_ecom">Storefront</label>
                            </div>
                        </div>
                    </div>

                    <!-- DETAIL -->
                    <div class="mb-3">
                        <label for="product_detail" class="form-label fw-semibold text-muted fs-13">Product Details / Specifications</label>
                        <textarea name="detail" id="product_detail" class="form-control px-3 py-2" rows="4" placeholder="Describe the specifications, features, warranty details..." style="border-radius: 8px;"></textarea>
                    </div>

                    <!-- IMAGE -->
                    <div class="mb-2">
                        <label for="product_image" class="form-label fw-semibold text-muted fs-13">Product Image</label>
                        <input type="file" name="image" id="product_image" class="form-control px-3 py-2" style="border-radius: 8px;" accept="image/*">
                        <div id="image_info" class="form-text text-muted fs-11 mt-1">JPEG, JPG, PNG, GIF up to 25MB (auto-compressed for fast performance).</div>
                    </div>

                    <!-- IMAGE PREVIEW -->
                    <div id="preview_container" class="mt-3 text-center d-none" style="border-radius: 8px; overflow: hidden; background: #f8f9fa; padding: 12px; border: 1px dashed rgba(0,0,0,0.1);">
                        <p class="fs-12 text-muted mb-2">Current Image Preview</p>
                        <img id="img_preview" src="" style="max-height: 120px; border-radius: 6px; object-fit: cover;">
                    </div>

                </div>
                <div class="modal-footer p-4 pt-0 border-0">
                    <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal" style="border-radius: 8px;">Cancel</button>
                    <button type="submit" name="save_product" class="btn btn-success px-4" style="border-radius: 8px;">Save Product</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
function openAddModal() {
    document.getElementById("productModalLabel").innerText = "Add New Product";
    document.getElementById("product_sno").value = "";
    document.getElementById("product_name").value = "";
    document.getElementById("product_price").value = "";
    document.getElementById("product_detail").value = "";
    document.getElementById("product_category").value = "Other";
    document.getElementById("product_stock_qty").value = "0";
    document.getElementById("product_ecom").checked = true;
    document.getElementById("product_image").value = "";
    document.getElementById("image_info").innerText = "JPEG, JPG, PNG, GIF up to 25MB (auto-compressed for fast performance).";
    
    document.getElementById("avail_yes").checked = true;

    document.getElementById("preview_container").classList.add("d-none");
    document.getElementById("img_preview").src = "";
}

function openEditModal(productData) {
    document.getElementById("productModalLabel").innerText = "Edit Product Details";
    document.getElementById("product_sno").value = productData.sno;
    document.getElementById("product_name").value = productData.name;
    document.getElementById("product_price").value = productData.price;
    document.getElementById("product_detail").value = productData.detail;
    document.getElementById("product_category").value = productData.category || "Other";
    document.getElementById("product_stock_qty").value = productData.stock_qty || 0;
    document.getElementById("product_ecom").checked = (parseInt(productData.is_ecommerce_visible || 0) === 1);
    document.getElementById("product_image").value = "";
    document.getElementById("image_info").innerText = "Leave empty to keep the current image.";

    if (productData.availability == 1) {
        document.getElementById("avail_yes").checked = true;
    } else {
        document.getElementById("avail_no").checked = true;
    }

    var previewContainer = document.getElementById("preview_container");
    var imgPreview = document.getElementById("img_preview");
    if (productData.image && productData.image !== "") {
        previewContainer.classList.remove("d-none");
        imgPreview.src = "../img/" + productData.image;
    } else {
        previewContainer.classList.add("d-none");
        imgPreview.src = "";
    }

    var myModal = new bootstrap.Modal(document.getElementById('productModal'));
    myModal.show();
}
</script>

<?php include('footer.php'); ?>

<script>
// Initialize DataTable for products AFTER footer.php loads jQuery+DataTables
$(document).ready(function() {
    $('#productListTable').DataTable({
        responsive: true,
        order: [[0, 'desc']],
        language: {
            searchPlaceholder: "Search products...",
            search: ""
        }
    });
});
</script>
