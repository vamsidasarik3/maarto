<div class="modal fade" id="globalConfirmModal" tabindex="-1" aria-labelledby="globalConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="globalConfirmForm" method="POST" action="">
                @csrf
                <input type="hidden" name="_method" id="globalConfirmMethod" value="DELETE">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="globalConfirmModalLabel">Confirm Action</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="confirm-message mb-0">Are you sure you want to proceed?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="globalConfirmSubmit" class="btn btn-danger">Confirm</button>
                </div>
            </form>
        </div>
    </div>
</div>
