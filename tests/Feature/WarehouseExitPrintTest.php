<?php

namespace Tests\Feature;

use App\Livewire\Warehouse\ExitTable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\WarehouseExitTestCase;

class WarehouseExitPrintTest extends WarehouseExitTestCase
{
    public static function phases(): array
    {
        return [[0, 'Inserito'], [1, 'Cucito'], [2, 'Assemblaggio'], [3, 'Spedizione']];
    }

    #[DataProvider('phases')]
    public function test_selected_rows_show_fabric_color_and_notes_instead_of_prices(int $phase, string $label): void
    {
        $id = $this->createRow();
        $this->createRow('Cliente non selezionato');
        if ($phase > 0) {
            $this->moveToPhase($id, $phase, 1.25);
        }

        $response = $this->printSelection([$id], $phase);
        $response->assertOk()
            ->assertSeeText('Fase: '.$label)
            ->assertSeeTextInOrder([
                'Prodotto', 'Tessuto / Colore / Note', 'Data ordine', 'Consegna', 'Q.ty fase',
                'Cliente dimostrativo', 'Riferimento dimostrativo', 'Divano dimostrativo',
                'Tessuto di prova / Blu / Nota dimostrativa', '06/11/2026', '16/12/2026',
                $phase === 0 ? '3' : '1,25',
            ])
            ->assertDontSee('Cliente non selezionato')
            ->assertDontSee('Valore')->assertDontSee('€')->assertDontSee('1.500,75');

        $row = $response->viewData('rows')->sole();
        $this->assertArrayNotHasKey('value', $row->getAttributes());
        $this->assertArrayNotHasKey('unit_price', $row->getAttributes());
    }

    public function test_missing_and_partial_variants_preserve_selection_order_and_escape_notes(): void
    {
        $first = $this->createRow('Cliente senza variante');
        $second = $this->createRow('Cliente con sola nota');
        DB::table('order_product_variables')->where('order_item_id', $first)->delete();
        DB::table('order_product_variables')->where('order_item_id', $second)->update([
            'fabric_id' => null, 'color_id' => null, 'color_notes' => 'Nota <b>speciale</b> & finitura',
        ]);

        $this->printSelection([$second, $first])->assertOk()
            ->assertSeeInOrder(['Cliente con sola nota', 'Nota <b>speciale</b> & finitura', 'Cliente senza variante', '—'])
            ->assertDontSee('<b>speciale</b>', false)
            ->assertDontSee(' / Nota <b>');
    }

    public function test_multiple_variants_print_once_per_item_with_the_correct_shipping_quantity(): void
    {
        $id = $this->createRow();
        $this->moveToPhase($id, 3, 1.25);
        $color = DB::table('colors')->insertGetId(['name' => '0', 'code' => 'ZERO']);
        DB::table('order_product_variables')->insert([
            'order_item_id' => $id, 'color_id' => $color, 'color_notes' => 'Seconda variante',
        ]);

        $response = $this->printSelection([$id], 3)->assertOk()
            ->assertSeeTextInOrder(['Tessuto di prova / Blu / Nota dimostrativa', '0 / Seconda variante', '1,25']);
        $this->assertCount(1, $response->viewData('rows'));
        $this->assertSame(1, substr_count($response->getContent(), 'Divano dimostrativo'));
    }

    private function printSelection(array $ids, int $phase = 0): TestResponse
    {
        $component = Livewire::test(ExitTable::class)->set('phase', $phase)
            ->set('selectedExitRowIds', $ids)->call('printSelectedRows')->assertDispatched('open-print-window');
        $url = collect($component->effects['dispatches'])->firstWhere('name', 'open-print-window')['params']['url'];

        return $this->get($url);
    }
}
