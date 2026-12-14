<div class="elements">
    <button type="button" class="btn btn-sm btn-success btn-labeled"
        wire:click="$dispatchTo('warehouse.warehouse-check-stock-detail', 'showAddForm')">
        <b><i class="icon-file-check"></i></b> {{ __t('warehouse.new_check_stock', 'New Check Stock') }}
    </button>
</div>
