<?php

namespace Tests\Feature;

use Filament\Facades\Filament;
use Tests\TestCase;

class FilamentErrorNotificationTest extends TestCase
{
    public function test_georgian_error_notification_is_readable_even_without_english_fallback(): void
    {
        app()->setLocale('ka');
        app('translator')->setFallback('ka');

        $notifications = Filament::getPanel('admin')->getErrorNotifications();

        $this->assertSame('მოთხოვნის შესრულება ვერ მოხერხდა', $notifications['']['title']);
        $this->assertSame(
            'გადაამოწმეთ, შენახულია თუ არა ცვლილებები და სცადეთ ხელახლა. თუ პრობლემა განმეორდება, დაუკავშირდით ადმინისტრატორს.',
            $notifications['']['body'],
        );
        $this->assertFalse($notifications['']['isHidden']);
        $this->assertFalse($notifications['']['isDisabled']);
        $this->assertTrue($notifications[419]['isDisabled']);
    }

    public function test_english_error_notification_is_readable(): void
    {
        app()->setLocale('en');

        $notification = Filament::getPanel('admin')->getErrorNotifications()[''];

        $this->assertSame('Unable to complete the request', $notification['title']);
        $this->assertSame(
            'Check whether your changes were saved before trying again. If the problem persists, contact the administrator.',
            $notification['body'],
        );
    }
}
