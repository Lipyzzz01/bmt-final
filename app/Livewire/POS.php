<?php

namespace App\Livewire;

use App\Models\Item;
use App\Models\Sale;
use Livewire\Component;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\SalesItem;
use Filament\Actions\Action;
use App\Models\PaymentMethod;
use Livewire\Attributes\Computed;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Query\Builder;
use Filament\Notifications\Notification;

class POS extends Component
{
    //properties
    public $items;
    public $customers;
    public $paymentMethods;
    public $search = '';
    public $cart = [];

    //properties for checkout
    public $customer_id = null;
    public $payment_method_id = null;
    public $paid_amount = 0;
    public $discount_amount = 0;
    public $customer_balance = 0;
    //flat amount not a percentage


    public function mount()
    {
        //load all the items,
        // $this->items = Item::with([
        //     'inventory' => function ($builder) {
        //         $builder->where('quantity', '>', 0);
        //     }
        // ])
        //     ->where('status', 'active')
        //     ->get();

        $this->items = Item::whereHas('inventory', function ($builder) {
            $builder->where('quantity', '>', 0);
        })
            ->with('inventory')
            ->where('status', 'active')
            ->get();
        //load customers
        $this->customers = Customer::all();

        //load payment methods
        $this->paymentMethods = PaymentMethod::all();
    }
    #[Computed]
    public function filteredItems()
    {
        if (empty($this->search)) {
            return $this->items;
        }

        return $this->items->filter(function ($item) {
            return str_contains(strtolower($item->name), strtolower($this->search))
                || str_contains(strtolower($item->sku), strtolower($this->search));
        });
    }

    #[Computed]
    public function subtotal()
    {
        return collect($this->cart)->sum(fn($item) => $item['price'] * $item['quantity']);
    }

    //placeholder for tax
    #[Computed]
    public function tax()
    {
        return $this->subtotal * 0; // 15%
    }

    #[Computed]
    public function totalBeforeDiscount()
    {
        return $this->subtotal + $this->tax;
    }

    #[Computed]
    public function total()
    {
        $discountedTotal = $this->totalBeforeDiscount - $this->discount_amount;

        return $discountedTotal;
    }

    #[Computed]
    public function change()
    {
        if ($this->paid_amount > $this->total) {
            return $this->paid_amount - $this->total;
        }
        return 0;
    }

    public function addToCart($itemId)
    {

        //access the item from db get its inventory
        $item = Item::find($itemId);

        //inventory
        $inventory = Inventory::where('item_id', $itemId)->first();
        if (!$inventory || $inventory->quantity <= 0) {
            Notification::make()
                ->title('This item is out of stock!')
                ->danger()
                ->send();
            return;
        }
        //
        if (isset($this->cart[$itemId])) {
            $currentQuantity = $this->cart[$itemId]['quantity'];
            if ($currentQuantity >= $inventory->quantity) {
                Notification::make()
                    ->title("Cannot add more. Only {$inventory->quantity} in stock")
                    ->danger()
                    ->send();
                return;
            }
            //add one items
            $this->cart[$itemId]['quantity']++;
        } else {
            $this->cart[$itemId] = [
                'id' => $item->id,
                'name' => $item->name,
                'sku' => $item->sku,
                'price' => $item->price,
                'quantity' => 1,
            ];
        }
    }

    //remove items from the cart
    public function removeFromCart($itemId)
    {
        unset($this->cart[$itemId]);
    }

    //update the quantity on the cart for that item
    public function updateQuantity($itemId, $quantity)
    {
        //ensure qunatoty of an item is not less than 1
        $quantity = max(1, (int) $quantity);

        //get inventory
        $inventory = Inventory::where('item_id', $itemId)->first();

        if ($quantity > $inventory->quantity) {
            Notification::make()
                ->title("Cannot add more. Only {$inventory->quantity} in stock")
                ->danger()
                ->send();
            $this->cart[$itemId]['quantity'] = $inventory->quantity;
        } else {
            $this->cart[$itemId]['quantity'] = $quantity;
        }
    }




    //checkout
    public function checkout()
    {
        if (empty($this->cart)) {
            Notification::make()->title('Failed Sale!')->body('Your cart is empty!')->danger()->send();
            return;
        }


        $customer = $this->customer_id ? Customer::find($this->customer_id) : null;


        if ($this->payment_method_id) {
            $paymentMethod = PaymentMethod::find($this->payment_method_id);
            if (strtolower($paymentMethod->name) === 'saldo') {
                if (!$customer) {
                    Notification::make()->title('No Customer Selected')->body('You must select a customer to use balance.')->danger()->send();
                    return;
                }

                if ($customer->balance < $this->total) {
                    Notification::make()->title('Insufficient Balance')->body('Customer balance is not enough.')->danger()->send();
                    return;
                }
            }
        }

        try {
            DB::beginTransaction();

            //penjualan
            $sale = Sale::create([
                'total' => $this->total,
                'paid_amount' => $this->paid_amount,
                'customer_id' => $this->customer_id,
                'payment_method_id' => $this->payment_method_id,
                'discount' => $this->discount_amount,
                'used_balance' => isset($paymentMethod) && strtolower($paymentMethod->name) === 'saldo'
            ]);

            foreach ($this->cart as $item) {
                SalesItem::create([
                    'sale_id' => $sale->id,
                    'item_id' => $item['id'],
                    'quantity' => $item['quantity'],
                    'price' => $item['price'],
                ]);

                $inventory = Inventory::where('item_id', $item['id'])->first();
                if ($inventory) {
                    $inventory->quantity -= $item['quantity'];
                    $inventory->save();
                }
            }

            // jika pembayaran pakai saldo, kurangi saldo customer
            if (isset($paymentMethod) && strtolower($paymentMethod->name) === 'saldo' && $customer) {
                $customer->balance -= $this->total;
                $customer->save();
            }

            DB::commit();

            $this->reset(['cart', 'search', 'customer_id', 'payment_method_id', 'paid_amount', 'discount_amount']);

            Notification::make()
                ->title('Sale Completed')
                ->body('Transaction saved successfully!')
                ->success()
                ->send();
        } catch (\Exception $th) {
            DB::rollBack();
            Notification::make()
                ->title('Failed Sale!')
                ->body('Error: ' . $th->getMessage())
                ->danger()
                ->send();
        }
    }



    public function render()
    {
        return view('livewire.p-o-s');
    }
}
