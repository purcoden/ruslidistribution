# au-postcodes.txt

Where each Australian suburb is, for "free delivery within x km" (`app/Modules/Sales/Support/Distance.php`).
One line per postcode: `postcode|SUBURB,latitude,longitude|…`, suburb names in capitals without spaces or signs.

Source: npm package `aus-postcode-suburbs` 1.3.2 (ISC licence), built on Matthew Proctor's Australian postcodes
(https://www.matthewproctor.com/australian_postcodes). Coordinates are suburb centres rounded to 3 decimals (about 100 m).
