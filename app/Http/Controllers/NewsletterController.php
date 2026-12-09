<?php

namespace App\Http\Controllers;

use App\Models\Newsletter;
use App\Models\Subscriber;
use App\Models\User;
use App\Services\Newsletter\SubscriberList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The public side of the newsletter: sign up, confirm, unsubscribe, and the account checkbox.
 *
 * Confirm and unsubscribe links open a page with a button instead of acting on the click: mail
 * scanners open every link in a mail, and must not confirm or unsubscribe anyone. The one exception
 * is the mail client's own one-click button (RFC 8058): a POST, which scanners do not send.
 */
class NewsletterController extends Controller
{
    public function signup(Request $request, SubscriberList $list): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'first_name' => ['nullable', 'string', 'max:100'],
        ]);
        $list->signup($data['email'], $data['first_name'] ?? null);

        return back()->with('status', 'Almost done: check your mailbox and click the link in our mail. Nothing arrives? Check the spam folder.');
    }

    public function showConfirm(string $token): View|Response
    {
        $subscriber = $this->find($token);
        if ($subscriber === null) {
            return $this->invalid();
        }

        return view('site.newsletter', ['state' => $subscriber->status === Subscriber::SUBSCRIBED ? 'confirmed' : 'confirm', 'token' => $token]);
    }

    public function confirm(string $token, SubscriberList $list): View|Response
    {
        $subscriber = $this->find($token);
        if ($subscriber === null || ! $list->confirm($subscriber)) {
            return $this->invalid();
        }

        return view('site.newsletter', ['state' => 'confirmed', 'token' => $token]);
    }

    public function showUnsubscribe(string $token): View|Response
    {
        $subscriber = $this->find($token);
        if ($subscriber === null) {
            return $this->invalid();
        }

        return view('site.newsletter', [
            'state' => $subscriber->status === Subscriber::UNSUBSCRIBED ? 'unsubscribed' : 'unsubscribe',
            'token' => $token,
            'newsletter' => request()->integer('n') ?: null,
        ]);
    }

    /** The button on the page, and the mail client's one-click POST ("List-Unsubscribe=One-Click"). */
    public function unsubscribe(Request $request, string $token, SubscriberList $list): View|Response
    {
        $subscriber = $this->find($token);
        if ($subscriber === null) {
            return $this->invalid();
        }

        $oneClick = $request->input('List-Unsubscribe') === 'One-Click';
        $newsletterId = $request->integer('n') ?: null;
        $list->unsubscribe($subscriber, $oneClick ? 'one-click' : 'link', $newsletterId !== null && Newsletter::whereKey($newsletterId)->exists() ? $newsletterId : null);

        return $oneClick ? response('Unsubscribed.', 200) : view('site.newsletter', ['state' => 'unsubscribed', 'token' => $token]);
    }

    public function account(Request $request, SubscriberList $list): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $wanted = $request->boolean('wanted');
        $list->setFromAccount($user, $wanted);

        return redirect()->route('account')->with('status', $wanted ? 'You get the newsletter from now on.' : 'You will not get the newsletter any more.');
    }

    private function find(string $token): ?Subscriber
    {
        return strlen($token) === 40 ? Subscriber::where('token', $token)->first() : null;
    }

    private function invalid(): Response
    {
        return response()->view('site.newsletter', ['state' => 'invalid', 'token' => null], 404);
    }
}
