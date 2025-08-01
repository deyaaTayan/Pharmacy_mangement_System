<?php

namespace App\Console\Commands;

use App\Models\Medicine;
use Exception;
use Illuminate\Console\Command;
use Throwable;

class RecalculateMedicineQuantity extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'recalculate:quantity';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'recalculate non-expired medicine quantity';


    public function handle()
    {
        try {

            $medicines = Medicine::with(['batches' => fn($batch) =>
            $batch->where('disabled', false)
            ->where('expiration_date', '>', now())])->get();

            $medicines->each(function ($medicine) {
                $availableQuantity = $medicine->batches->where('expiration_date', '>', now())
                    ->where('disabled', false)->sum('quantity');

                $medicine->quantity = $availableQuantity;
                $medicine->save();
            });
            $this->info('medicine quantity recalculated successfully');
            
        } catch (Throwable  $e) {
            $this->warn('something went wring when calculating medicine quantities');
            $this->error($e->getMessage());
            
        }
    }
}
