<?php

namespace App\Notifications;

use App\Models\Course;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class EngagementStallNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Course $course,
        public readonly string $engagementStatus,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $messages = [
            'not_started' => "لم تبدأ بعد كورس «{$this->course->title}». ابدأ الدرس الأول الآن!",
            'at_risk' => "اشتقنا لتفاعلك في كورس «{$this->course->title}». واصل تقدمك قبل أن تتراكم الدروس.",
            'stalled' => "توقفت عن متابعة كورس «{$this->course->title}» منذ أكثر من أسبوع. عد وأكمل رحلتك التعليمية!",
        ];

        $body = $messages[$this->engagementStatus] ?? $messages['at_risk'];

        return [
            'title' => "تذكير بمتابعة: {$this->course->title}",
            'body' => $body,
            'action_url' => "/courses/{$this->course->id}",
            'type' => 'course_engagement_stall',
            'course_id' => $this->course->id,
            'course_title' => $this->course->title,
            'engagement_status' => $this->engagementStatus,
            'message' => $body,
        ];
    }
}
