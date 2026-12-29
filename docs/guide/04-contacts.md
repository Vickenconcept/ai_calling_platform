# Contacts

Contacts live in lists. A person can be in several, and is always in at least one: people without a list go to **Unsorted**.

## Importing a file

- The file needs a header row with a phone column. Names like *Phone Number*, *Mobile* or *Telephone* work too.
- Files from Excel and Google Sheets are read as they are, with commas, semicolons or tabs.
- Local numbers such as `0803…` are read using the workspace's country.
- Up to **{{csv_rows}} rows** in one file. With more, the customer is told how many were read.
- Someone already in the contacts is updated, not added twice.
- A row with a bad number is skipped, and the customer sees which row and why.

## Never call again

A person is never called when any of these is true:

- they were marked **Do not call**
- they said on a call that they do not want to be called
- the import file said they refused

This lasts even if the contact is deleted and added again.
