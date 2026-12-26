@canroute('finances.payments.destroy')
<form action="{{ route('finances.payments.destroy', $payment) }}" method="POST" class="d-inline"
    onsubmit="return confirm('Delete this payment? The amount will be due again on the invoice.');">
    @csrf
    @method('DELETE')
    <button type="submit" class="btn btn-sm btn-danger" title="Delete"><i class="bi bi-trash"></i></button>
</form>
@endcanroute
