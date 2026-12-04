#!/usr/bin/python3
"""Send the text on stdin as an email. Usage: mail.py "Subject" """
import os
import smtplib
import ssl
import sys
from email.message import EmailMessage
from email.utils import formatdate, make_msgid

to = os.environ.get("BACKUP_MAIL_TO")
sender = os.environ.get("BACKUP_MAIL_FROM")
host = os.environ.get("BACKUP_SMTP_HOST")
if not (to and sender and host):
    sys.exit("Email not configured: set BACKUP_MAIL_TO, BACKUP_MAIL_FROM and BACKUP_SMTP_HOST")

message = EmailMessage()
message["Subject"] = sys.argv[1]
message["From"] = sender
message["To"] = to
message["Date"] = formatdate(localtime=True)
message["Message-ID"] = make_msgid(domain=sender.split("@")[-1])
message.set_content(sys.stdin.read())

with smtplib.SMTP(host, int(os.environ.get("BACKUP_SMTP_PORT") or 25), timeout=30) as smtp:
    smtp.ehlo()
    if smtp.has_extn("starttls"):
        smtp.starttls(context=ssl.create_default_context())
        smtp.ehlo()
    smtp.send_message(message)
