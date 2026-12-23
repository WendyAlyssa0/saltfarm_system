        </div>
    </main>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const dropdownButtons = document.querySelectorAll('.sidebar-dropdown-btn');

    dropdownButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            const icon = this.querySelector('.bi-chevron-down');

            if (icon) {
                icon.style.transition = '0.2s ease';
            }
        });
    });
});
</script>


<
<?php
$flashModal = $_SESSION['flash_modal'] ?? null;
unset($_SESSION['flash_modal']);
?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
/* Keep the actual page visible behind all SweetAlert modals */
.swal2-container.swal2-backdrop-show {
    background: rgba(0, 0, 0, 0.12) !important;
}
</style>

<script>
// Reusable warning, error, and information modal
function saltAlert(message, title = 'Notice', icon = 'warning') {
    return Swal.fire({
        icon: icon,
        title: title,
        text: String(message),
        confirmButtonText: 'OK',
        confirmButtonColor: '#0b3c5d',
        backdrop: 'rgba(0, 0, 0, 0.12)'
    });
}

// Reusable confirmation for forms
function saltConfirmSubmit(event, form, message) {
    if (form.dataset.modalConfirmed === '1') {
        delete form.dataset.modalConfirmed;
        return true;
    }

    event.preventDefault();

    const submitter = event.submitter || null;

    Swal.fire({
        icon: 'question',
        title: 'Please Confirm',
        text: message,
        showCancelButton: true,
        confirmButtonText: 'Confirm',
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#0b3c5d',
        cancelButtonColor: '#64748b',
        backdrop: 'rgba(0, 0, 0, 0.12)'
    }).then(function (result) {
        if (result.isConfirmed) {
            form.dataset.modalConfirmed = '1';

            if (submitter && submitter.form === form) {
                form.requestSubmit(submitter);
            } else {
                form.requestSubmit();
            }
        }
    });

    return false;
}

// Show PHP success/error messages on the destination page
document.addEventListener('DOMContentLoaded', function () {
    const flashModal = <?php echo json_encode(
        $flashModal,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ); ?>;

    if (flashModal && typeof Swal !== 'undefined') {
        Swal.fire({
            icon: flashModal.icon || 'info',
            title: flashModal.title || 'Notice',
            text: flashModal.text || '',
            confirmButtonText: 'OK',
            confirmButtonColor: '#0b3c5d',
            backdrop: 'rgba(0, 0, 0, 0.12)',
            allowOutsideClick: false
        });
    }
});
</script>


</body>
</html>