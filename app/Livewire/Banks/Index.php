<?php

namespace App\Livewire\Banks;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\CashSession;
use App\Models\CreditNote;
use App\Models\Payment;
use App\Models\SupplierPayment;
use App\Services\TreasuryService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Caja y bancos: saldos por cuenta, movimientos, gastos, transferencias, conciliación y flujo. */
#[Layout('components.layouts.app')]
#[Title('Caja y bancos')]
class Index extends Component
{
    use HasFlashMessages, WithPagination;

    #[Url(as: 'cuenta', except: '')]
    public string $account = '';

    #[Url(as: 'categoria', except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $search = '';

    #[Url(as: 'pendientes', except: false)]
    public bool $unreconciled = false;

    // Movimiento manual
    public bool $showMovement = false;

    public string $mvAccount = '';

    public string $mvType = 'egreso';

    public string $mvCategory = 'gastos';

    public string $mvAmount = '';

    public string $mvDate = '';

    public string $mvConcept = '';

    public ?string $mvReference = null;

    // Transferencia
    public bool $showTransfer = false;

    public string $trFrom = '';

    public string $trTo = '';

    public string $trAmount = '';

    public string $trDate = '';

    // Cuenta
    public bool $showAccount = false;

    public string $acName = '';

    public string $acType = 'banco';

    public ?string $acBank = null;

    public ?string $acLast4 = null;

    public string $acOpening = '0';

    public function mount(): void
    {
        $this->authorize('bancos.ver');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['account', 'category', 'search', 'unreconciled'], true)) {
            $this->resetPage();
        }
    }

    public function openMovement(string $type): void
    {
        $this->authorize('bancos.gestionar');
        $this->resetValidation();
        $this->mvType = $type === 'ingreso' ? 'ingreso' : 'egreso';
        $this->mvCategory = $this->mvType === 'ingreso' ? 'otros_ingresos' : 'gastos';
        $this->mvAccount = $this->account ?: (string) BankAccount::active()->where('type', 'banco')->orderByDesc('is_default')->value('id');
        $this->mvAmount = '';
        $this->mvDate = today()->toDateString();
        $this->mvConcept = '';
        $this->mvReference = null;
        $this->showMovement = true;
    }

    public function saveMovement(TreasuryService $treasury): void
    {
        $this->authorize('bancos.gestionar');
        $this->validate([
            'mvAccount' => ['required', 'exists:bank_accounts,id'],
            'mvType' => ['required', Rule::in(['ingreso', 'egreso'])],
            'mvCategory' => ['required', Rule::in(BankTransaction::MANUAL)],
            'mvAmount' => ['required', 'numeric', 'gt:0'],
            'mvDate' => ['required', 'date', 'before_or_equal:today'],
            'mvConcept' => ['required', 'string', 'max:150'],
            'mvReference' => ['nullable', 'string', 'max:100'],
        ], attributes: ['mvAccount' => 'cuenta', 'mvAmount' => 'monto', 'mvConcept' => 'concepto', 'mvDate' => 'fecha']);

        $ok = $this->attempt(fn () => $treasury->manual(BankAccount::findOrFail($this->mvAccount), $this->mvType, (float) $this->mvAmount, Carbon::parse($this->mvDate),
            $this->mvCategory, $this->mvConcept, $this->mvReference, auth()->user()), ($this->mvType === 'ingreso' ? 'Ingreso' : 'Gasto').' registrado.');

        if ($ok) {
            $this->showMovement = false;
        }
    }

    public function openTransfer(): void
    {
        $this->authorize('bancos.gestionar');
        $this->resetValidation();
        $this->trFrom = (string) BankAccount::active()->where('type', 'caja')->value('id');
        $this->trTo = (string) BankAccount::active()->where('type', 'banco')->orderByDesc('is_default')->value('id');
        $this->trAmount = '';
        $this->trDate = today()->toDateString();
        $this->showTransfer = true;
    }

    public function saveTransfer(TreasuryService $treasury): void
    {
        $this->authorize('bancos.gestionar');
        $this->validate([
            'trFrom' => ['required', 'exists:bank_accounts,id'],
            'trTo' => ['required', 'exists:bank_accounts,id', 'different:trFrom'],
            'trAmount' => ['required', 'numeric', 'gt:0'],
            'trDate' => ['required', 'date', 'before_or_equal:today'],
        ], ['trTo.different' => 'Elige dos cuentas distintas.'], ['trAmount' => 'monto']);

        $ok = $this->attempt(fn () => $treasury->transfer(BankAccount::findOrFail($this->trFrom), BankAccount::findOrFail($this->trTo), (float) $this->trAmount, Carbon::parse($this->trDate), user: auth()->user()), 'Transferencia registrada.');

        if ($ok) {
            $this->showTransfer = false;
        }
    }

    public function openAccount(): void
    {
        $this->authorize('bancos.gestionar');
        $this->resetValidation();
        $this->reset(['acName', 'acBank', 'acLast4']);
        $this->acType = 'banco';
        $this->acOpening = '0';
        $this->showAccount = true;
    }

    public function saveAccount(): void
    {
        $this->authorize('bancos.gestionar');
        $this->validate([
            'acName' => ['required', 'string', 'max:60'],
            'acType' => ['required', Rule::in(array_keys(BankAccount::TYPES))],
            'acBank' => ['nullable', 'string', 'max:40'],
            'acLast4' => ['nullable', 'digits:4'],
            'acOpening' => ['required', 'numeric', 'min:0'],
        ], attributes: ['acName' => 'nombre', 'acLast4' => 'terminación', 'acOpening' => 'saldo inicial']);

        $account = BankAccount::create([
            'name' => $this->acName, 'type' => $this->acType, 'bank' => $this->acBank, 'last4' => $this->acLast4,
            'opening_balance' => $this->acOpening,
            'is_default' => ! BankAccount::where('type', $this->acType)->exists(),
        ]);

        $this->success("Cuenta {$account->label()} creada.");
        $this->showAccount = false;
    }

    public function toggleReconciled(int $id, TreasuryService $treasury): void
    {
        $this->authorize('bancos.gestionar');
        $tx = BankTransaction::findOrFail($id);
        $treasury->reconcile($tx, $tx->reconciled_at === null);
    }

    public function render(TreasuryService $treasury)
    {
        $accounts = BankAccount::active()->orderBy('type')->orderByDesc('is_default')->orderBy('name')->get();
        $balances = $accounts->mapWithKeys(fn (BankAccount $a) => [$a->id => $a->balance()]);
        $pending = BankTransaction::whereNull('reconciled_at')->selectRaw('bank_account_id, COUNT(*) as n')->groupBy('bank_account_id')->pluck('n', 'bank_account_id');

        $query = BankTransaction::query()->with(['account', 'source'])
            ->when($this->account, fn ($q) => $q->where('bank_account_id', $this->account))
            ->when($this->category, fn ($q) => $q->where('category', $this->category))
            ->when($this->unreconciled, fn ($q) => $q->whereNull('reconciled_at'))
            ->when($this->search, fn ($q) => $q->where(fn ($q) => $q->where('concept', 'like', "%{$this->search}%")->orWhere('reference', 'like', "%{$this->search}%")))
            ->orderByDesc('date')->orderByDesc('id');

        $flow = $treasury->cashFlow(today()->subMonths(5)->startOfMonth(), today(), $this->account ? (int) $this->account : null);
        $month = $flow->last();

        return view('livewire.banks.index', [
            'accounts' => $accounts,
            'balances' => $balances,
            'pending' => $pending,
            'total' => $balances->sum(),
            'transactions' => $query->paginate(20),
            'flow' => $flow,
            'month' => $month,
            'links' => fn (BankTransaction $tx) => $this->sourceLink($tx),
        ]);
    }

    /** Enlace al documento que originó el movimiento, si el usuario puede verlo. */
    private function sourceLink(BankTransaction $tx): ?array
    {
        $s = $tx->source;
        $user = auth()->user();

        return match (true) {
            $s instanceof Payment && $user->can('ventas.ver') => [route('sales.show', $s->sale_id), $s->sale?->folio],
            $s instanceof SupplierPayment && $user->can('compras.ver') => [route('purchases.show', $s->purchase_order_id), $s->purchaseOrder?->folio],
            $s instanceof CashSession && ($user->can('caja.supervisar') || $user->can('pos.usar')) => [route('cash.show', $s), $s->folio],
            $s instanceof CreditNote && $user->can('ventas.ver') => [route('sales.show', $s->sale_id), $s->folio],
            default => null,
        };
    }
}
