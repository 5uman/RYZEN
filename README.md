# RescueMind
### AI-Assisted Disaster Management & Emergency Response Platform for Nepal

**RescueMind** is an intelligent disaster management platform designed to support emergency response and disaster preparedness in Nepal. It aims to help people access emergency information, identify disaster risks, and improve coordination during critical situations using AI-powered assistance and interactive mapping.


## Team Members

   Name 
-  Mohammad Aftab Alam 
-  Suman Prasad Singh 
-  Nimish Thakur 
-  Rahul Kumar Thakur 

## AI Tools Used
- GitHub Copilot
- ChatGPT

## Development Tools
- XAMPP
- Visual Studio Code
- Trace Code

## Technology Stack

 -Technology  Purpose 
 -PHP 8+ | Backend |development 
 -MariaDB / MySQL  Database management 
 -Bootstrap 5  Responsive user interface 
 -Leaflet.js | Interactive maps 
 -OpenStreetMap | Geographic map data 
 -Chart.js | Data visualization 
 -Google Gemini API | AI-powered assistance 

## Security Considerations

- Gemini API keys must never be exposed in JavaScript or public HTML files.
- API credentials will be stored securely using the `GEMINI_API_KEY` environment variable or a protected `config/gemini.key` file.
- For the AI response planner, create a Gemini API key in Google AI Studio and store only its raw value in `config/gemini.key` (no quotes or `GEMINI_API_KEY=` prefix). Never paste the key into chat or commit it.
- Database credentials should be kept outside publicly accessible files.
- Server-side validation will be used to protect application inputs.

##  Project Objectives

1. Improve access to disaster-related information in Nepal.
2. Support faster and more informed emergency response.
3. Provide interactive maps for disaster-related information.
4. Use AI to assist users with disaster-related queries.
5. Promote disaster awareness and preparedness.

## Our Vision

To build a smarter, safer, and more disaster-resilient Nepal through technology, artificial intelligence, and accessible emergency information.


**RescueMind — Technology for Safety. Intelligence for Survival.**

## Operational response features

- The Command Centre separates live and demo incidents, available teams, supplies, and mapped locations.
- Emergency reports calculate an advisory priority estimate from injuries, affected people, vulnerabilities, access, evacuation, and essential needs. Coordinators must review it.
- Resource recommendations use reported needs and unreserved stock, favoring the nearest mapped warehouse. Allocations reserve stock and keep live and demo records separate.
- Rescue Route Intelligence compares OSRM road-network alternatives and flags proximity to reported access issues. Routes require human verification; live and demo locations cannot be mixed.
- AI response plans use the configured Gemini API key. Generating a plan sends incident details and summarized stock to Google; reporter identity and exact coordinates are excluded. Review incident descriptions for personal details first.

## Brand assets

- The supplied full logo is `assets/images/rescuemind-logo.jpeg`; its shield emblem is used in the shared navigation.