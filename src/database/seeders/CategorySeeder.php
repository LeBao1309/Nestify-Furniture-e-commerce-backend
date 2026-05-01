<?php
namespace Database\Seeders;
use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $roots = ['Phòng khách', 'Phòng ngủ', 'Phòng ăn'];
        $children = [
            'Phòng khách' => ['Ghế sofa', 'Bàn trà', 'Kệ TV', 'Tủ kệ'],
            'Phòng ngủ'   => ['Giường ngủ', 'Tủ quần áo', 'Bàn đầu giường'],
            'Phòng ăn'    => ['Bàn ăn', 'Ghế ăn', 'Tủ bếp'],
        ];

        foreach ($roots as $rootName) {
            $root = Category::firstOrCreate(
                ['slug' => Str::slug($rootName)],
                ['name' => $rootName, 'parent_id' => null]
            );
            foreach ($children[$rootName] as $childName) {
                Category::firstOrCreate(
                    ['slug' => Str::slug($childName)],
                    ['name' => $childName, 'parent_id' => $root->id]
                );
            }
        }
    }
}
