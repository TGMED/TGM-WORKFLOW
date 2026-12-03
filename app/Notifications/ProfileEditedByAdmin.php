<?php

namespace App\Notifications;

use App\Enums\NotificationTopic;
use App\Models\User;
use App\Notifications\Messages\PanelMailMessage;
use App\Services\Push\PushMessage;
use Illuminate\Support\HtmlString;

/**
 * Tells a member of staff that a super admin has changed their HR record, and
 * what was changed.
 *
 * It names the fields, never their values: a mail can be forwarded or read
 * over a shoulder, and a BVN or account number has no business in it. The
 * person can see the values themselves on their profile.
 */
class ProfileEditedByAdmin extends TopicNotification
{
    /**
     * @param  array<int, string>  $changes  one line per thing changed
     */
    public function __construct(protected array $changes, protected string $editedBy) {}

    public function topic(): NotificationTopic
    {
        return NotificationTopic::ProfileEdited;
    }

    /**
     * @return array<int, string>
     */
    public function changes(): array
    {
        return $this->changes;
    }

    public function toMail(object $notifiable): PanelMailMessage
    {
        return (new PanelMailMessage)
            ->subject('Your profile has been updated')
            ->greeting('Hello '.$this->firstName($notifiable).',')
            ->line("{$this->editedBy} has made changes to your profile on Workflow. Here is what was changed:")
            ->panel($this->list())
            ->line('You can see your details as they now stand on your profile. If anything is wrong, or you did not expect this change, let the people team know.')
            ->action('View my profile', $this->link('/profile'));
    }

    public function toFcm(User $notifiable): PushMessage
    {
        return PushMessage::make(
            'Your profile has been updated',
            "{$this->editedBy} changed: ".implode(', ', $this->changes),
            $this->link('/profile'),
        );
    }

    protected function list(): HtmlString
    {
        return new HtmlString(implode("<br>\n", array_map(
            fn (string $change): string => '&bull; '.e($change),
            $this->changes,
        )));
    }

    protected function firstName(object $notifiable): string
    {
        return $notifiable instanceof User
            ? explode(' ', trim($notifiable->name))[0]
            : 'there';
    }
}
