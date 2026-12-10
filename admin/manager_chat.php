<?php include('header.php'); ?>

<?php
// Fetch all managers for the sidebar list
$managers_q = mysqli_query($con, "SELECT sno, fname, lname, email, profile_image FROM manager ORDER BY fname ASC");
$managers = [];
while ($m = mysqli_fetch_assoc($managers_q)) {
    $managers[] = $m;
}

// Determine selected manager
$selected_manager_id = isset($_GET['manager_id']) ? intval($_GET['manager_id']) : 0;
if ($selected_manager_id === 0 && count($managers) > 0) {
    $selected_manager_id = intval($managers[0]['sno']);
}

$selected_manager = null;
if ($selected_manager_id > 0) {
    $stmt = $con->prepare("SELECT sno, fname, lname, email, profile_image FROM manager WHERE sno = ?");
    $stmt->bind_param("i", $selected_manager_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $selected_manager = $res->fetch_assoc();
}

$chat_ticket_id = 'AM_chat_' . $selected_manager_id;

// Handle message submission
if (isset($_POST['send_msg']) && $selected_manager_id > 0) {
    $message = isset($_POST['message']) ? trim($_POST['message']) : '';
    $attachment_html = '';

    // Process Photo Attachment
    if (!empty($_POST['image_base64'])) {
        $saved_img = compress_and_save_chat_image($_POST['image_base64'], '../img/');
        if ($saved_img) {
            $attachment_html .= format_chat_attachment_html($saved_img, 'image', '', '../img/');
        }
    }

    // Process PDF Attachment
    if (!empty($_POST['pdf_base64'])) {
        $pdf_name = !empty($_POST['pdf_name']) ? $_POST['pdf_name'] : 'Document.pdf';
        $saved_pdf = save_chat_pdf_document($_POST['pdf_base64'], $pdf_name, '../img/');
        if ($saved_pdf && !empty($saved_pdf['filename'])) {
            $attachment_html .= format_chat_attachment_html($saved_pdf['filename'], 'pdf', $saved_pdf['original_name'], '../img/');
        }
    }

    if (!empty($attachment_html)) {
        if (!empty($message)) {
            $message .= "<br/>" . $attachment_html;
        } else {
            $message = $attachment_html;
        }
    }

    if (!empty($message)) {
        $stmt = $con->prepare("INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('Admin', ?, ?, ?, NOW())");
        $stmt->bind_param("iss", $u_user_id, $chat_ticket_id, $message);
        $stmt->execute();
        
        // Notify manager
        addNotification($con, 'Manager', $selected_manager_id, 'New message from Admin', "Admin sent you a message.", "admin_chat.php");
    }
    // If it's a POST request (not AJAX), redirect
    if (!isset($_GET['ajax_post'])) {
        echo "<script>window.location.href='manager_chat.php?manager_id=" . $selected_manager_id . "';</script>";
        exit;
    }
}

// Fetch chat messages logic
function getChatMessagesHtml($con, $chat_ticket_id, $selected_manager_id) {
    $stmt = $con->prepare("
        SELECT th.*, m.fname as m_fname, m.lname as m_lname, a.name as a_name 
        FROM ticket_history th
        LEFT JOIN manager m ON th.user_type='Manager' AND th.user_id = m.sno
        LEFT JOIN admin a ON th.user_type='Admin' AND th.user_id = a.sno
        WHERE th.ticket_id = ?
        ORDER BY th.sno ASC
    ");
    $stmt->bind_param("s", $chat_ticket_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $html = '';
    while ($c = $result->fetch_assoc()) {
        $is_me = ($c['user_type'] == 'Admin');
        if ($c['user_type'] == 'Manager') {
            $name = $c['m_fname'] . " " . $c['m_lname'];
        } else if ($c['user_type'] == 'Admin') {
            $name = "Admin";
        } else {
            $name = $c['user_type'];
        }
        
        $align = $is_me ? 'justify-content-end' : 'justify-content-start';
        $bubble = $is_me ? 'chat-message-sent' : 'chat-message-received';
        $time = date('h:i A | d-M', strtotime($c['date_time']));
        
        // Allow safe attachment HTML tags
        $clean_msg = strip_tags($c['message'], '<a><img><div><i><small><span><br><p><b><strong><button>');

        $html .= '
        <div class="chat-message-row d-flex ' . $align . ' mb-3">
            <div class="chat-message-bubble ' . $bubble . '">
                <div class="chat-message-sender">
                    ' . h($name) . '
                    <span class="badge bg-soft-light text-muted ms-1" style="font-size: 9px;">' . $c['user_type'] . '</span>
                </div>
                <div class="chat-message-text">' . $clean_msg . '</div>
                <div class="chat-message-time">' . $time . '</div>
            </div>
        </div>';
    }
    return $html;
}

// AJAX request check
if (isset($_GET['ajax']) && $selected_manager_id > 0) {
    ob_clean();
    echo getChatMessagesHtml($con, $chat_ticket_id, $selected_manager_id);
    exit;
}
?>

<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">
            <!-- Title -->
            <div class="row">
                <div class="col-12">
                    <div class="page-title-box d-sm-flex align-items-center justify-content-between bg-galaxy-transparent">
                        <h4 class="mb-sm-0">Manager Direct Chats</h4>
                        <div class="page-title-right">
                            <ol class="breadcrumb m-0">
                                <li class="breadcrumb-item"><a href="index.php">Dashboard</a></li>
                                <li class="breadcrumb-item active">Manager Chats</li>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Chat Split Layout -->
            <div class="row">
                <!-- Managers List (Left Pane) -->
                <div class="col-xl-3 col-lg-4">
                    <div class="card card-height-100" style="border: 1px solid var(--platform-card-border); background: var(--platform-card-bg); box-shadow: var(--platform-card-shadow); border-radius: 12px; height: 580px;">
                        <div class="card-header border-bottom py-3 px-3">
                            <h5 class="card-title mb-0 fs-14"><i class="ri-user-voice-line align-middle me-1"></i> Managers</h5>
                        </div>
                        <div class="card-body p-0" style="overflow-y: auto;">
                            <div class="list-group list-group-flush">
                                <?php if (count($managers) === 0) { ?>
                                    <div class="p-3 text-center text-muted">No managers found in the system.</div>
                                <?php } else {
                                    foreach ($managers as $m) {
                                        $active = ($m['sno'] == $selected_manager_id) ? 'active bg-soft-primary' : '';
                                        $img = !empty($m['profile_image']) ? '../img/' . $m['profile_image'] : 'assets/images/users/avatar-2.jpg';
                                ?>
                                        <a href="manager_chat.php?manager_id=<?php echo $m['sno']; ?>" class="list-group-item list-group-item-action py-3 px-3 border-bottom d-flex align-items-center gap-3 <?php echo $active; ?>">
                                            <img src="<?php echo $img; ?>" class="rounded-circle avatar-xs" style="object-fit: cover;">
                                            <div class="flex-grow-1" style="min-width: 0;">
                                                <h6 class="mb-0 fs-13 text-truncate"><?php echo h($m['fname'] . ' ' . $m['lname']); ?></h6>
                                                <small class="text-muted text-truncate d-block fs-11"><?php echo h($m['email']); ?></small>
                                            </div>
                                        </a>
                                <?php }
                                } ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Chat Conversation (Right Pane) -->
                <div class="col-xl-9 col-lg-8">
                    <?php if ($selected_manager) { ?>
                        <div class="card card-height-100" style="border: 1px solid var(--platform-card-border); background: var(--platform-card-bg); box-shadow: var(--platform-card-shadow); border-radius: 12px; overflow: hidden; height: 580px; display: flex; flex-direction: column;">
                            <div class="card-header border-bottom py-3 px-4 d-flex align-items-center gap-3">
                                <?php 
                                $selected_img = !empty($selected_manager['profile_image']) ? '../img/' . $selected_manager['profile_image'] : 'assets/images/users/avatar-2.jpg';
                                ?>
                                <img src="<?php echo $selected_img; ?>" class="rounded-circle avatar-xs" style="object-fit: cover;">
                                <div>
                                    <h5 class="card-title mb-0 fs-14"><?php echo h($selected_manager['fname'] . ' ' . $selected_manager['lname']); ?></h5>
                                    <span class="text-muted fs-11"><?php echo h($selected_manager['email']); ?></span>
                                </div>
                            </div>

                            <div class="card-body p-4 chat-conversation-box" id="chat-box" style="flex-grow: 1; overflow-y: auto;">
                                <?php echo getChatMessagesHtml($con, $chat_ticket_id, $selected_manager_id); ?>
                            </div>

                            <div class="card-footer chat-input-footer border-top p-3 bg-light">
                                <form id="chat-form" method="POST" action="">
                                    <!-- Hidden attachment payloads -->
                                    <input type="hidden" name="image_base64" id="image_base64">
                                    <input type="hidden" name="pdf_base64" id="pdf_base64">
                                    <input type="hidden" name="pdf_name" id="pdf_name">

                                    <!-- Image Preview Container -->
                                    <div id="image_preview_container" class="align-items-center mb-2 p-2 border rounded bg-white" style="display:none; position: relative;">
                                        <img id="image_preview" src="" style="max-height: 70px; border-radius: 6px; border: 1px solid #ddd;" class="me-2">
                                        <span class="badge bg-success me-2" id="image_size_badge">Photo Ready</span>
                                        <button type="button" id="remove_image_btn" class="btn btn-sm btn-danger btn-icon ms-auto rounded-circle">
                                            <i class="ri-close-line"></i>
                                        </button>
                                    </div>

                                    <!-- PDF Preview Container -->
                                    <div id="pdf_preview_container" class="align-items-center mb-2 p-2 border rounded bg-white" style="display:none; position: relative;">
                                        <i class="ri-file-pdf-2-fill text-danger fs-28 me-2"></i>
                                        <div class="flex-grow-1 overflow-hidden me-2" style="min-width:0;">
                                            <div id="pdf_preview_filename" class="fw-bold text-truncate" style="font-size:13px;">document.pdf</div>
                                            <small id="pdf_preview_size" class="text-muted" style="font-size:11px;">PDF Attachment</small>
                                        </div>
                                        <button type="button" id="remove_pdf_btn" class="btn btn-sm btn-danger btn-icon rounded-circle">
                                            <i class="ri-close-line"></i>
                                        </button>
                                    </div>

                                    <div class="d-flex align-items-center gap-1">
                                        <!-- Photo input (Mobile gallery / camera) -->
                                        <input type="file" id="chat_image_input" accept="image/*" style="display:none;">
                                        <button type="button" class="btn btn-soft-primary rounded-pill px-3 py-2 d-inline-flex align-items-center gap-1 me-1 chat-attach-btn" id="capture_image_btn" title="Photo Gallery / Camera" style="background: rgba(59, 130, 246, 0.12); color: #2563eb; border: 1px solid rgba(59, 130, 246, 0.25); font-size: 13px; font-weight: 500; transition: all 0.2s ease;">
                                            <i class="ri-image-add-fill fs-16"></i>
                                            <span>Photo</span>
                                        </button>
                                        
                                        <!-- PDF Document input -->
                                        <input type="file" id="chat_pdf_input" accept="application/pdf,.pdf" style="display:none;">
                                        <button type="button" class="btn btn-soft-danger rounded-pill px-3 py-2 d-inline-flex align-items-center gap-1 me-2 chat-attach-btn" id="attach_pdf_btn" title="Attach PDF Document" style="background: rgba(239, 68, 68, 0.12); color: #dc2626; border: 1px solid rgba(239, 68, 68, 0.25); font-size: 13px; font-weight: 500; transition: all 0.2s ease;">
                                            <i class="ri-file-pdf-2-fill fs-16"></i>
                                            <span>PDF</span>
                                        </button>

                                        <textarea name="message" id="chat-message-input" class="form-control flex-grow-1" rows="2" placeholder="Type your message here... (Press Enter to Send, Shift+Enter for new line)" required autocomplete="off" style="border-radius: 10px; resize: none;"></textarea>
                                        <button type="submit" class="btn btn-primary rounded-circle p-0 d-inline-flex align-items-center justify-content-center ms-2" name="send_msg" style="width: 42px; height: 42px; min-width: 42px; box-shadow: 0 3px 8px rgba(13, 110, 253, 0.3);">
                                            <i class="ri-send-plane-2-line fs-18"></i>
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    <?php } else { ?>
                        <div class="card card-height-100 d-flex align-items-center justify-content-center p-5 text-center" style="border: 1px solid var(--platform-card-border); background: var(--platform-card-bg); box-shadow: var(--platform-card-shadow); border-radius: 12px; height: 580px;">
                            <div class="avatar-lg bg-soft-primary rounded-circle mb-3 d-flex align-items-center justify-content-center text-primary fs-32 mx-auto">
                                <i class="ri-message-3-line"></i>
                            </div>
                            <h5>No Chat Selected</h5>
                            <p class="text-muted max-width-320">Select a manager from the left sidebar to start or continue a direct chat conversation.</p>
                        </div>
                    <?php } ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($selected_manager) { ?>
<script>
document.addEventListener("DOMContentLoaded", function() {
    var chatBox = document.getElementById("chat-box");
    var chatForm = document.getElementById("chat-form");
    var messageInput = document.getElementById("chat-message-input");
    var selectedManagerId = "<?php echo $selected_manager_id; ?>";

    var captureBtn = document.getElementById('capture_image_btn');
    var imageInput = document.getElementById('chat_image_input');
    var attachPdfBtn = document.getElementById('attach_pdf_btn');
    var pdfInput = document.getElementById('chat_pdf_input');
    
    var imgPreviewContainer = document.getElementById('image_preview_container');
    var previewImg = document.getElementById('image_preview');
    var removeImgBtn = document.getElementById('remove_image_btn');
    var base64ImgInput = document.getElementById('image_base64');
    var imgSizeBadge = document.getElementById('image_size_badge');

    var pdfPreviewContainer = document.getElementById('pdf_preview_container');
    var pdfFilenameDiv = document.getElementById('pdf_preview_filename');
    var pdfSizeSmall = document.getElementById('pdf_preview_size');
    var removePdfBtn = document.getElementById('remove_pdf_btn');
    var base64PdfInput = document.getElementById('pdf_base64');
    var pdfNameInput = document.getElementById('pdf_name');

    // Scroll to bottom
    function scrollToBottom() {
        chatBox.scrollTop = chatBox.scrollHeight;
    }
    scrollToBottom();

    function updateRequiredState() {
        if ((base64ImgInput && base64ImgInput.value !== '') || 
            (base64PdfInput && base64PdfInput.value !== '') || 
            (messageInput && messageInput.value.trim() !== '')) {
            messageInput.required = false;
        } else {
            messageInput.required = true;
        }
    }

    function clearAttachments() {
        if (imageInput) imageInput.value = '';
        if (base64ImgInput) base64ImgInput.value = '';
        if (previewImg) previewImg.src = '';
        if (imgPreviewContainer) imgPreviewContainer.style.display = 'none';

        if (pdfInput) pdfInput.value = '';
        if (base64PdfInput) base64PdfInput.value = '';
        if (pdfNameInput) pdfNameInput.value = '';
        if (pdfPreviewContainer) pdfPreviewContainer.style.display = 'none';

        updateRequiredState();
    }

    // 1. Photo Compression
    if (captureBtn && imageInput) {
        captureBtn.addEventListener('click', function() { imageInput.click(); });
        imageInput.addEventListener('change', function(e) {
            var file = e.target.files[0];
            if (!file) return;

            var reader = new FileReader();
            reader.onload = function(event) {
                var img = new Image();
                img.onload = function() {
                    var canvas = document.createElement('canvas');
                    var max_dim = 1920;
                    var width = img.width;
                    var height = img.height;

                    if (width > max_dim || height > max_dim) {
                        if (width >= height) {
                            height = Math.round((height * max_dim) / width);
                            width = max_dim;
                        } else {
                            width = Math.round((width * max_dim) / height);
                            height = max_dim;
                        }
                    }

                    canvas.width = width;
                    canvas.height = height;
                    var ctx = canvas.getContext('2d');
                    ctx.drawImage(img, 0, 0, width, height);

                    var compressedBase64 = canvas.toDataURL('image/jpeg', 0.82);
                    previewImg.src = compressedBase64;
                    imgPreviewContainer.style.display = 'flex';
                    base64ImgInput.value = compressedBase64;

                    var compKb = Math.round((compressedBase64.length * 3 / 4) / 1024);
                    if (imgSizeBadge) imgSizeBadge.textContent = 'Compressed (' + compKb + ' KB)';
                    updateRequiredState();
                };
                img.src = event.target.result;
            };
            reader.readAsDataURL(file);
        });
    }

    if (removeImgBtn) removeImgBtn.addEventListener('click', clearAttachments);

    // 2. PDF Attachment
    if (attachPdfBtn && pdfInput) {
        attachPdfBtn.addEventListener('click', function() { pdfInput.click(); });
        pdfInput.addEventListener('change', function(e) {
            var file = e.target.files[0];
            if (!file) return;

            if (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) {
                alert('Only PDF documents are allowed.');
                return;
            }

            var reader = new FileReader();
            reader.onload = function(event) {
                base64PdfInput.value = event.target.result;
                pdfNameInput.value = file.name;
                pdfFilenameDiv.textContent = file.name;
                var pdfKb = Math.round(file.size / 1024);
                pdfSizeSmall.textContent = 'PDF Document (' + (pdfKb > 1024 ? (pdfKb/1024).toFixed(1) + ' MB' : pdfKb + ' KB') + ')';
                pdfPreviewContainer.style.display = 'flex';
                updateRequiredState();
            };
            reader.readAsDataURL(file);
        });
    }

    if (removePdfBtn) removePdfBtn.addEventListener('click', clearAttachments);

    // AJAX Polling for new messages
    function pollMessages() {
        fetch("manager_chat.php?manager_id=" + selectedManagerId + "&ajax=1")
            .then(response => response.text())
            .then(html => {
                var wasAtBottom = chatBox.scrollHeight - chatBox.clientHeight <= chatBox.scrollTop + 50;
                chatBox.innerHTML = html;
                if (wasAtBottom) {
                    scrollToBottom();
                }
            })
            .catch(err => console.error("Polling error:", err));
    }
    setInterval(pollMessages, 3000);

    // AJAX submit form
    chatForm.addEventListener("submit", function(e) {
        e.preventDefault();
        var msg = messageInput.value.trim();
        var imgData = base64ImgInput ? base64ImgInput.value : '';
        var pdfData = base64PdfInput ? base64PdfInput.value : '';
        var pdfName = pdfNameInput ? pdfNameInput.value : '';

        if (!msg && !imgData && !pdfData) return;

        var formData = new FormData();
        formData.append("send_msg", "1");
        formData.append("message", msg);
        if (imgData) formData.append("image_base64", imgData);
        if (pdfData) formData.append("pdf_base64", pdfData);
        if (pdfName) formData.append("pdf_name", pdfName);

        messageInput.value = "";
        clearAttachments();

        fetch("manager_chat.php?manager_id=" + selectedManagerId + "&ajax_post=1", {
            method: "POST",
            body: formData
        })
        .then(() => {
            pollMessages();
        })
        .catch(err => console.error("Send error:", err));
    });

    // Send message on Enter press (Shift+Enter to add a line break)
    messageInput.addEventListener("keydown", function(e) {
        if (e.key === "Enter" && !e.shiftKey) {
            e.preventDefault();
            chatForm.dispatchEvent(new Event("submit"));
        }
    });

    messageInput.addEventListener("input", updateRequiredState);
});
</script>
<?php } ?>

<?php include('footer.php'); ?>
