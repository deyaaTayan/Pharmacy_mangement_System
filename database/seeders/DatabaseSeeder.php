<?php

namespace Database\Seeders;

use App\Models\Supplier;
use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    
    public function run(): void
    {
        
        // $this->call(AdminSeeder::class) ;
        
        Supplier::create([
            'name'=> 'sdmsd' ,
            'phone' => 'asd' ,
            'address' => 'sdnsdsd'
        ]);

    }
}
