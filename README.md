# Member List for XenForo 2.3

A vBulletin-style member list: every member in one table, sortable by clicking any column header (click again to flip the direction).

## Features (v1.0.0)

- **Public page** at `/memberlist/` (Members > Member list in the navigation), visible to registered members. Guests are asked to log in.
- **Columns**: member (avatar, name, user title), group, joined, last activity, messages (links to the member's posts), reaction score, trophy points, location. Admin CP > Users > User customization > Member list > **Columns** **Settings** holds everything on one screen: rows per page, default sort, and which columns each list (public and admin) shows and in what order. Dates show as dd/mm/yyyy.
- **Staff-only column**: last IP address, shown to anyone who can view IP addresses (XenForo's own *View IP addresses* permission).
- **Letter bar** (All, #, A–Z, А–Я), name search, group filter, rows per page (25/50/100/200), paging. Links keep the current sort and filters, so a view can be bookmarked or shared.
- **Privacy**: members who hide their online status show a dash for last activity (and sort as "never") except to staff who can bypass privacy. Only valid, unbanned accounts are listed publicly.
- **Admin page** (Admin CP > Users > User customization > Member list): the same table with email, account state (including banned), a state filter, links to edit each member and to other accounts on the same IP, plus an "Update IP addresses now" button.
- **IP addresses**: each member's most recent IP comes from XenForo's IP log, picked up hourly and whenever staff open the list.
- **Russian**: Russian phrases ship inside the add-on and are written into every Russian language on install and upgrade. No language file to import.

## Permissions

| Permission | Default |
|---|---|
| Member list permissions > View the member list | Registered |
| General > View IP addresses (XenForo) | controls the IP column |

## Building

`php dev/build.php --zip` regenerates `src/addons/MemberList/_data` from `dev/` and writes `releases/MemberList-<version>.zip`. Bump the version in `addon.json` for each upload. Release zips are kept in `dist/`.
