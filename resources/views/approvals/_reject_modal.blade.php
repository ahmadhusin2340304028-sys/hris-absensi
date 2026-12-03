<x-modal id="rejectModal" title="Tolak pengajuan" data-title-create="Tolak pengajuan" data-title-edit="Tolak pengajuan">
    <form method="POST" action="#" data-ajax @isset($redirect) data-redirect="{{ $redirect }}" @else data-refresh="#approvalTable" @endisset>
        @csrf
        <div class="modal-body">
            <x-form.textarea id="reject_note" name="note" label="Alasan penolakan" :required="true" maxlength="500" rows="3"
                help="Alasan ini dikirim ke pemohon." />
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="submit" class="btn btn-danger">Tolak pengajuan</button>
        </div>
    </form>
</x-modal>
