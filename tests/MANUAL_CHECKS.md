# Browser acceptance checks

Run after importing `sql/moviezzz.sql` into an empty `moviezzz` database and configuring `app/config.local.php`. Use at least three accounts: the first one registered (the admin) and two members.

## Accounts

1. Register three accounts using different emails/usernames. The first account must become the admin and see **Admin Dashboard**; the other two must be members. Duplicate email and username must fail without leaving extra contacts/users. Inspect the account tables.
2. Log in, log out, and try an incorrect password. A manually modified request that submits a role ID must still create a member.
3. Register with a password under 12 characters. It must be rejected with a message in characters, not bytes. A name with accented letters (for example "Zoë") must count each letter once.

## Movies and reviews

4. View Orbit at Dawn: two genres, two actors and two directors should appear, and the release date should read "Mar 15, 2024". An Unfinished Map should show unknown runtime/date/rating, and its card should say "Runtime unknown".
5. Submit 5 stars for a movie from the first account and 1 star from the second. The average should be 3.0 with "2 reviews". Editing the first rating to 3 should give 2.0 with 2 reviews, not a third review, and the review should show "edited".
6. A new review must start at "Choose…", not 5 stars. Saving without choosing must be rejected. An existing review must keep its stars when the form reopens.
7. Leave review text blank with a valid star rating. It should save. Submit text such as `<script>alert(1)</script>` and confirm it displays literally, without executing. Review text must line up with the name above it (no indent).
8. Verify a second user cannot alter the first user's review by adding or changing a `user_id` form field. The handler ignores submitted user IDs and uses the session.
9. Submit 0 or 6 stars in a modified request. It must be rejected. Remove/change the form token: request should receive HTTP 403.
10. Like another user's review, then click Like again: the like must be removed. Switch to Dislike: the count must move from likes to dislikes. Your own review must show no Like/Dislike buttons. After each click the page should return to that review, not the top.
11. Delete your review. "Delete my review" must ask "Yes, delete" first, and the page must say "Your review was deleted."
12. Save a favorite twice (including a repeat request). Only one row should exist, and the page should say "Added to your favorites." Remove it and verify it disappears from the Favorites page. An empty Favorites page must say "You haven't saved any favorites yet."
13. Set available time to 90 minutes. The initial fixtures return The Last Bus Home (88) and Weekend on Mars (82). Set time to 82: only Weekend on Mars remains. Clear time: unknown runtime may appear again.
14. Combine the Comedy genre and a minimum rating. Results must satisfy both criteria. Unrated movies disappear only when a minimum rating is selected.
15. Try every Sort by option in both directions. Sorting by stars must keep unrated movies at the end, and sorting by runtime must keep unknown runtimes at the end, in both directions. A card's synopsis must stop after 3 lines; the movie page shows all of it. Cards must say "1 review", not "1 reviews".
16. Copy a review link and open it logged out. It should open the movie page with the visible review anchor. A localhost URL only works on a machine serving this project; external sharing requires deployment later.

## Suggestions and adding movies

17. As a member, click "Don't see a movie? Suggest it!" and send a title, year and note. A year outside 1880–2100 must be rejected. Logged out, the page must ask you to log in.
18. As the admin, the **Movie suggestions** tab must show the suggestion with a badge count. "Add this movie" must open Add a movie with the title filled in and the year and note shown, and saving must mark the suggestion as added. Dismiss and "Move back to new" must work.
19. As the admin, "Add a movie" must appear next to "Suggest it!"; members must not see it, and opening `add_movie.php` as a member must give HTTP 403. Only the title is required. An impossible date such as 2023-02-30 must be rejected.
20. As the admin, open the ⋯ menu on a movie card and on a movie page and choose **Edit movie**. The same form must open filled in, "Save changes" must update the movie and its genres, and its reviews and favorites must stay. Members must not see the ⋯ menu.

## Forums

21. Start a thread with and without a movie. "Discuss this movie in the forums" on a movie page must list only that movie's threads.
22. Comment on a thread, then reply to the comment, then reply to that reply. Each level must indent with a thread line, clicking the name/time line must collapse it, and after posting the page must return to the new reply with a short yellow highlight that fades.
23. Upvote another user's thread, click again to remove it, then downvote. You must not be able to vote on your own thread.
24. Edit your own reply and thread. Both must show "edited". Other users must not see Edit/Delete on your posts, and a modified request from them must be rejected.
25. Delete a reply that has replies under it. It must show "[deleted]" and the replies must stay. Delete a reply with no replies: it must disappear. Delete a thread that others replied to: the title stays, the author and opening post become "[deleted]", and the replies stay. Delete a thread with no replies: it must disappear from the list.
26. Times must read "just now", "5 min ago", "3 days ago" and so on; hovering shows the exact time. Anything a year or older shows only the date.

## Reports and moderation

27. Report another user's review, thread and reply. You must see "Reported" in gray; other members and the author must not see "Reported" at all; the admin must see it in red. Reporting the same item twice must create only one report. You must not be able to report your own posts.
28. As the admin, the **Flagged reviews** and **Flagged forums** tabs must list the reports with badge counts. "Go to review", "Go to forum" and "Go to reply" must open the right place. Hide and Dismiss report must work from the dashboard (and, for threads and replies, on the forum page itself), and both must remove the item from the flagged list.
29. After a report is dismissed, the same person must not be able to report that item again, but a different member must.
30. Hide a review. It must disappear and the public average/count must change. Editing that review from its author's account must keep it hidden. "Show all reviews" must list it with Restore.
31. Hide a comment that has replies. Members must see "[removed]" with the replies still readable; the admin must still see the text marked Hidden. Hide a whole thread: members must get "Thread not found" and the admin must still be able to open and restore it.

## Users tab

32. As the admin, open **Users**. Every account must be listed with join date, post count and times reported. Opening a user must show their name, email, role and every review, thread and reply, with currently reported items first.
33. Try every sort (joined, posts, reported) in both directions.
34. Deactivate a member. They must be logged out on their next click and unable to log in, and their posts must stay visible. Admin accounts must have no Deactivate button. Reactivate them and confirm they can log in again.

## Layout

35. Open the site at a narrow browser width. Confirm forms, cards and navigation remain usable. Buttons must come in two sizes only (regular for page forms, compact on cards and comments), and form buttons must not stretch across the whole form.
