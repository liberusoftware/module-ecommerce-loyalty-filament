{{-- A table on a page rather than a resource, because there is no model behind
     it: "this ledger will not replay" is the answer to walking the entries in
     order, and it is not expressible as a column or a query. --}}
<x-filament-panels::page>
    {{ $this->table }}
</x-filament-panels::page>
