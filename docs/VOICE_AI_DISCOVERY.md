# Maarto — Voice AI Communication Discovery

**Status:** Discovery Only (Awaiting Client Approval — **No Voice AI code or paid provider integration implemented**)

---

## 1. Business Use Cases
1. **Booking Confirmation & Reminder Calls (Outbound):** Automated voice confirmation after a customer books a home service and 2-hour pre-arrival reminders.
2. **Order / Service Status Inquiry (Inbound):** Customers calling to check technician ETA, booking status, or rescheduling options.
3. **Provider Dispatch & Availability Check (Outbound):** Automated confirmation calls to assigned technicians for urgent same-day slots.
4. **Post-Service Feedback Collection (Outbound):** Brief 2-question CSAT call for customers who did not submit an in-app review.

---

## 2. Language Requirements (If Approved)
- **Primary Languages:** **Telugu**, **Hindi**, and **English** (code-mixed Indian English / Hinglish / Tenglish support recommended for natural comprehension).
- **Voice Selection:** Regionally natural neural voices (Indian English `en-IN`, Hindi `hi-IN`, Telugu `te-IN`) with adjustable speech rate for clarity.

---

## 3. Communication Flows (Inbound vs. Outbound) & Human Handoff
- **Outbound Flows:** Triggered only by explicit platform events (e.g., booking confirmed, technician en route), respecting DND windows (09:00–21:00 IST) and retry limits (max 2 attempts).
- **Inbound Flows:** IVR / AI greeting → intent classification (status check, reschedule, complaint) → authenticated lookup via caller phone number (`users.phone`).
- **Human Handoff Requirements:**
  - Immediate transfer to a live support agent on: (a) negative sentiment/escalation keywords, (b) 2 failed speech recognitions, (c) payment/refund disputes, or (d) customer pressing `0` / saying "speak to agent".
  - Pass full call transcript and booking/customer context to the agent screen.

---

## 4. Customer Consent & Privacy Requirements
- **Explicit Opt-In:** Separate consent checkbox during onboarding/profile settings (`voice_notifications_consent`) — never enabled by default for marketing.
- **DND Compliance:** Respect India TRAI DND rules for promotional vs. transactional calls.
- **Data Minimization & Retention:** Mask OTPs/payment details; never speak sensitive credentials; auto-purge call recordings/transcripts after 90 days unless flagged for dispute resolution.
- **Disclosure:** Automated greeting must clearly state it is a Maarto virtual assistant and inform the caller if the call is recorded.

---

## 5. Provider Shortlist & Estimated Integration Costs

| Provider | Strengths (Indian Languages) | Indicative Cost Range |
|---|---|---|
| **Sarvam AI / Gnani.ai** | Strong native Telugu, Hindi, and Indian English ASR/TTS | ~₹1.50 – ₹4.00 / minute |
| **Exotel + AI Voice Agent** | Native Indian telephony, DND compliance, easy SIP/webhook handoff | Telephony ~₹0.40–₹0.80/min + AI API |
| **Twilio + OpenAI Realtime / ElevenLabs** | Flexible global programmable voice, WebSocket streaming | ~$0.03 – $0.12 / minute |

*Note: Indicative estimates only; final pricing depends on monthly call volume and concurrency.*

---

## 6. Technical Feasibility & Client Approval Requirements
- **Feasibility:** High — Laravel can trigger outbound calls via queued jobs (`jobs` table already exists) and receive webhook callbacks over HTTPS.
- **Blocked Until Client Decision:**
  1. Selection of approved use cases (transactional reminders vs. inbound support).
  2. Approval of languages (Telugu, Hindi, English).
  3. Selection of telephony/AI vendor & budget sign-off.
  4. Legal sign-off on consent wording and call-recording policy.
