<?php

namespace Tests\Feature;

use Tests\TestCase;

class ClientShowcaseTest extends TestCase
{
    public function test_guest_can_go_straight_to_a_price_or_a_turnkey_request(): void
    {
        $this->withoutVite()->get('/')->assertOk()
            ->assertSeeInOrder(['Что даёт Лапа?', 'Сколько стоит?', 'Как получить у себя?'])
            ->assertSee('Установить приложение')->assertSee('Свой вариант')
            ->assertSee('Оставить заявку')->assertSee('tel:+712345678')
            ->assertSee('method="dialog"', false);
        $this->assertFileDoesNotExist(public_path('index.html'));
    }

    public function test_each_offer_opens_at_the_listed_price(): void
    {
        $home = $this->withoutVite()->get('/');
        foreach (['1' => '12 000 ₽', '2' => '15 000 ₽', '3' => '20 000 ₽', 'house' => '25 000 ₽'] as $key => $price) {
            $url = route('offer', $key);
            $home->assertSee($url)->assertSee($price)->assertSee($url.'#customize');
            $this->get($url)->assertOk()->assertSee($price)->assertSee('Изменить под себя');
        }
        $this->get('/komplekt/unknown')->assertNotFound();
    }

    public function test_two_room_offer_includes_lighting_and_optional_socket(): void
    {
        $page = $this->withoutVite()->get('/komplekt/2')->assertOk()
            ->assertSee('Двухкомнатная квартира')->assertSee('ночным режимом')
            ->assertSee('Один хаб')->assertSee('Умная розетка')->assertSee('Озеркалить')
            ->assertSee('Заказать в один клик')->assertSee('Проконсультироваться');
        foreach (['Прихожая', 'Санузел', 'Кухня', 'Гостиная', 'Спальня'] as $room) {
            $page->assertSee($room);
        }
        foreach (config('showcase.scenes') as $scene) {
            $page->assertSee($scene['title']);
        }
    }
}
