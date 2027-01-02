<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientShowcaseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_public_links_are_open_to_guests_but_excluded_from_search(): void
    {
        $this->withoutVite();
        foreach (['/', '/?from=demo', '/komplekt/1', '/komplekt/2?from=demo', '/komplekt/3', '/komplekt/house'] as $url) {
            $this->get($url)->assertOk()
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        }
    }

    public function test_guest_can_preview_both_installation_paths_on_every_showcase_page(): void
    {
        $this->withoutVite();
        foreach (['/', '/komplekt/1', '/komplekt/2', '/komplekt/3', '/komplekt/house'] as $url) {
            $page = $this->get($url)->assertOk()
                ->assertSeeInOrder([
                    'Путь к вашему умному дому', 'Демо', 'Установлю сам', 'Под ключ',
                    'Выбор комплекта', 'Оплата', 'Комплектация', 'Настройка и проверка',
                    'Доставка', 'Установка', 'Дом работает!', '1 из 7 · Выбор комплекта',
                ])
                ->assertSee('На первом выезде')->assertSee('На втором выезде')
                ->assertSee('Посмотреть этапы в демо');
            $this->assertSame(7, substr_count($page->getContent(), 'data-step="'));
            $this->assertSame(1, substr_count($page->getContent(), 'aria-current="step"'));
        }
    }

    public function test_guest_can_go_straight_to_a_price_or_a_turnkey_request(): void
    {
        $this->withoutVite()->get('/')->assertOk()
            ->assertSeeInOrder([
                'Что даёт Лапа?', 'Примеры комплектов', 'Комплект для однушки', 'Комплект для двушки',
                'Комплект для трёшки', 'Комплект для дома', 'Как получить у себя?',
                'Сделайте всё за меня', 'Приезжайте, подберите оборудование, согласуйте со мной стоимость.',
                'Затем привезите, установите и настройте.', 'Оставить заявку',
                'Подберу комплект и установлю сам', 'Настройте, проверьте и пришлите мне комплект с инструкцией.',
                'Подобрать комплект', 'Готовый комплект', 'Свой вариант',
            ])
            ->assertDontSee('Сколько стоит?')->assertSee('Удобное время первого выезда')
            ->assertSee('Установить приложение')->assertSee('Для заявки достаточно телефона.')
            ->assertSee('Оставить заявку')->assertSee('tel:+712345678')
            ->assertSee('method="dialog"', false);
        $this->assertFileDoesNotExist(public_path('index.html'));
    }

    public function test_each_offer_opens_at_the_listed_price(): void
    {
        $home = $this->withoutVite()->get('/');
        foreach (['1' => '12 000 ₽', '2' => '15 000 ₽', '3' => '20 000 ₽', 'house' => '25 000 ₽'] as $key => $price) {
            $url = route('offer', $key);
            $home->assertSee($url)->assertSee($price)->assertSee('href="'.$url.'" data-kit', false);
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
